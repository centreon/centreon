<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

declare(strict_types=1);

/**
 * Loads the configuration generation dataset, generates the configuration of its poller, and compares it with the
 * configuration the code of another branch generates for the same dataset.
 *
 * Usage:
 *   php qualify.php load <size>             load the central poller of the installer (when missing) and dataset-<size>.sql
 *   php qualify.php scenarios <size> [--baseline <code tree> --current <code tree>
 *                                [--baseline-ref <branch>] [--baseline-commit <sha>]]
 *
 * scenarios removes any previous dataset and loads it. Without --baseline, the code of this repository generates the
 * poller twice: both generations must succeed and give the same objects. With --baseline, the code of both trees
 * (directories holding the code of a branch, TREE_ENTRIES: in CI, the target branch and this one) generates the poller from a Centreon root built the same way for both, and:
 *   - the files must hold the same objects, compared one by one: headers, the order of the objects and the order of
 *     the lists Engine does not depend on (members, contacts, groups, parents, tags) are ignored, and encrypted values,
 *     random, are masked. A change of order only is reported, without failing;
 *   - each code generates the poller COMPARISON_RUNS times, alternately, the median kept: the scenarios fail when this
 *     branch sends more than 5 % more SQL statements, uses more than 5 % more PHP memory, or is more than 20 % slower.
 * The report is printed as plain-text tables, and appended in Markdown to the GitHub job summary when
 * $GITHUB_STEP_SUMMARY is set.
 *
 * The databases are the ones of the Centreon configuration (config/centreon.config.php). The SQL statements are read
 * from the global counter of the server: use a database that nothing else uses, such as the CI one. The dataset ids
 * are fixed (dataset-S.sql): the database must hold no other object in these ranges.
 */

const POLLER_ID = 1;
// Differing objects shown per file, and the length a shown line is cut at.
const SAMPLE_SIZE = 5;
const LINE_LENGTH = 160;

// Comparison with a baseline code: generations per code (median kept), the slowdown allowed for the variations of a
// shared machine, and the growth allowed for the code a pull request adds.
const COMPARISON_RUNS = 3;
const ALLOWED_SLOWDOWN = 1.2;
const ALLOWED_MEMORY_GROWTH = 1.05;
const ALLOWED_SQL_GROWTH = 1.05;

// Comma-separated lists whose order Engine does not depend on. "use" (templates) is ordered and stays out.
const UNORDERED_LISTS = [
    'members', 'hostgroups', 'servicegroups', 'contacts', 'contact_groups', 'parents', 'group_tags', 'category_tags',
    'host_name', 'hostgroup_name', 'servicegroup_name', 'dependent_host_name', 'dependent_hostgroup_name',
    'dependent_servicegroup_name',
];

// Values of the installer macros used to create the central poller: any fixed value, the same for both codes.
const INSTALLER_MACROS = [
    'address' => '127.0.0.1', 'admin_password' => 'unused', 'broker_etc' => '/etc/centreon-broker',
    'centreon_dir' => '/usr/share/centreon/', 'centreon_engine_connectors' => '/usr/lib64/centreon-connector',
    'centreon_engine_lib' => '/usr/lib64/centreon-engine', 'centreon_engine_stats_binary' => '/usr/sbin/centenginestats',
    'centreon_log' => '/var/log/centreon', 'centreon_varlib' => '/var/lib/centreon',
    'centreonbroker_etc' => '/etc/centreon-broker', 'centreonbroker_lib' => '/usr/share/centreon/lib/centreon-broker',
    'centreonbroker_varlib' => '/var/lib/centreon-broker', 'centreonplugins' => '/usr/lib/centreon/plugins',
    'db_password' => 'unused', 'db_storage' => 'centreon_storage', 'db_user' => 'centreon', 'email' => 'admin@localhost',
    'firstname' => 'admin', 'GORGONE_PASSWORD' => 'unused', 'GORGONE_USER' => 'centreon-gorgone', 'lastname' => 'admin',
    'mail' => '/usr/bin/mail', 'MAILER' => '/usr/bin/mail', 'monitoring_binary' => '/usr/sbin/centengine',
    'monitoring_etc' => '/etc/centreon-engine', 'monitoring_var_lib' => '/var/lib/centreon-engine',
    'monitoring_varlog' => '/var/log/centreon-engine', 'plugin_dir' => '/usr/lib64/nagios/plugins', 'port' => '3306',
    'rrdtool_dir' => '/usr/bin/rrdtool',
];
const INSTALLER_FILES = [
    'www/install/insertMacros.sql',
    'www/install/insertCommands.sql',
    'www/install/insertTimeperiods.sql',
    'www/install/var/baseconf/centreon-engine.sql',
    'www/install/var/baseconf/centreon-broker.sql',
];

// Code of a branch: what a tree given with --baseline or --current holds. Everything the generation loads from paths
// relative to its own files must be there: a file linked to this repository would load the configuration of this
// repository instead of the root's.
const TREE_ENTRIES = ['www', 'src', 'config', 'lib', 'GPL_LIB', 'api', 'bootstrap.php', 'container.php', 'composer.json'];

const EXIT_IDENTICAL = 0;
const EXIT_DIFFERENT = 1;
const EXIT_ERROR = 2;

/**
 * @param array<string, string> $settings the $conf_centreon array of centreon.conf.php
 * @param 'db'|'dbcstg' $databaseKey
 */
function connect(array $settings, string $databaseKey): PDO
{
    $host = $databaseKey === 'dbcstg' ? $settings['hostCentstorage'] : $settings['hostCentreon'];

    return new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s', $host, $settings['port'], $settings[$databaseKey]),
        $settings['user'],
        $settings['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

/**
 * Runs the statements of an SQL file one by one, so that an error in any of them stops the run (PDO::exec() on a
 * multi-statement string only reports an error of the first statement).
 *
 * The files end every statement with ";" at the end of a line, and their comments are full "--" lines.
 *
 * @param array<string, string> $macros values of the @name@ placeholders of the file
 */
function runSqlFile(PDO $pdo, string $path, array $macros = []): int
{
    $content = file_get_contents($path);
    if ($content === false) {
        throw new RuntimeException("Cannot read {$path}");
    }
    foreach ($macros as $name => $value) {
        $content = str_replace('@' . $name . '@', $value, $content);
    }
    $lines = array_filter(
        explode("\n", $content),
        static fn (string $line): bool => ! str_starts_with(ltrim($line), '--'),
    );
    $statements = array_filter(
        array_map('trim', preg_split('/;\s*$/m', implode("\n", $lines)) ?: []),
        static fn (string $statement): bool => $statement !== '',
    );
    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }

    return count($statements);
}

/**
 * Creates the central poller with its Engine and Broker configuration as the installer does, unless it exists: the
 * schema of the CI holds the base configuration, without any poller.
 */
function loadCentralPoller(PDO $configuration): void
{
    $exists = (int) $configuration->query('SELECT COUNT(*) FROM nagios_server WHERE id = ' . POLLER_ID)->fetchColumn();
    if ($exists > 0) {
        return;
    }
    $projectRoot = dirname(__DIR__, 2);
    $configuration->exec('SET foreign_key_checks = 0');
    try {
        foreach (INSTALLER_FILES as $file) {
            runSqlFile($configuration, $projectRoot . '/' . $file, INSTALLER_MACROS);
        }
    } finally {
        $configuration->exec('SET foreign_key_checks = 1');
    }
    fwrite(STDERR, "Central poller created from the installer files\n");
}

/**
 * Removes every object of the dataset (dataset-S.sql gives the id ranges), so that it can be loaded again.
 */
function removeDataset(PDO $configuration): void
{
    $statements = [
        'DELETE FROM dependency_serviceParent_relation WHERE dependency_dep_id BETWEEN 8001 AND 8200',
        'DELETE FROM dependency_serviceChild_relation WHERE dependency_dep_id BETWEEN 8001 AND 8200',
        'DELETE FROM dependency_hostParent_relation WHERE dependency_dep_id BETWEEN 8001 AND 8200',
        'DELETE FROM dependency_hostChild_relation WHERE dependency_dep_id BETWEEN 8001 AND 8200',
        'DELETE FROM dependency WHERE dep_id BETWEEN 8001 AND 8200',
        'DELETE FROM escalation_service_relation WHERE escalation_esc_id BETWEEN 7001 AND 7010',
        'DELETE FROM escalation_host_relation WHERE escalation_esc_id BETWEEN 7001 AND 7010',
        'DELETE FROM escalation_contactgroup_relation WHERE escalation_esc_id BETWEEN 7001 AND 7010',
        'DELETE FROM escalation WHERE esc_id BETWEEN 7001 AND 7010',
        'DELETE FROM contactgroup_service_relation WHERE contactgroup_cg_id BETWEEN 6001 AND 6005',
        'DELETE FROM contactgroup_host_relation WHERE contactgroup_cg_id BETWEEN 6001 AND 6005',
        'DELETE FROM contact_service_relation WHERE contact_id BETWEEN 5001 AND 5020',
        'DELETE FROM contact_host_relation WHERE contact_id BETWEEN 5001 AND 5020',
        'DELETE FROM contactgroup_contact_relation WHERE contactgroup_cg_id BETWEEN 6001 AND 6005',
        'DELETE FROM contact_hostcommands_relation WHERE contact_contact_id BETWEEN 5001 AND 5020',
        'DELETE FROM contact_servicecommands_relation WHERE contact_contact_id BETWEEN 5001 AND 5020',
        'DELETE FROM contactgroup WHERE cg_id BETWEEN 6001 AND 6005',
        'DELETE FROM contact WHERE contact_id BETWEEN 5001 AND 5020',
        'DELETE FROM service_categories_relation WHERE sc_id BETWEEN 4001 AND 4023',
        'DELETE FROM service_categories WHERE sc_id BETWEEN 4001 AND 4023',
        'DELETE FROM servicegroup_relation WHERE servicegroup_sg_id BETWEEN 3001 AND 3030',
        'DELETE FROM servicegroup WHERE sg_id BETWEEN 3001 AND 3030',
        'DELETE FROM hostcategories_relation WHERE hostcategories_hc_id BETWEEN 2001 AND 2023',
        'DELETE FROM hostcategories WHERE hc_id BETWEEN 2001 AND 2023',
        'DELETE FROM on_demand_macro_service WHERE svc_svc_id BETWEEN 900001 AND 1999999',
        'DELETE FROM host_service_relation WHERE service_service_id BETWEEN 900001 AND 1999999',
        'DELETE FROM extended_service_information WHERE service_service_id BETWEEN 900001 AND 1999999',
        'DELETE FROM service WHERE service_id BETWEEN 900001 AND 1999999',
        'DELETE FROM host_hostparent_relation WHERE host_host_id BETWEEN 90001 AND 199999',
        'DELETE FROM on_demand_macro_host WHERE host_host_id BETWEEN 90001 AND 199999',
        'DELETE FROM hostgroup_relation WHERE host_host_id BETWEEN 90001 AND 199999',
        'DELETE FROM hostgroup_hg_relation WHERE hg_parent_id BETWEEN 1001 AND 1055',
        'DELETE FROM host_template_relation WHERE host_host_id BETWEEN 90001 AND 199999',
        'DELETE FROM ns_host_relation WHERE host_host_id BETWEEN 90001 AND 199999',
        'DELETE FROM extended_host_information WHERE host_host_id BETWEEN 90001 AND 199999',
        'DELETE FROM host WHERE host_id BETWEEN 90001 AND 199999',
        'DELETE FROM hostgroup WHERE hg_id BETWEEN 1001 AND 1055',
        'DELETE FROM command WHERE command_id BETWEEN 90001 AND 90004',
        'DROP TABLE IF EXISTS cg_digit, cg_seq, cg_tpl',
    ];
    $configuration->exec('SET foreign_key_checks = 0');
    try {
        foreach ($statements as $statement) {
            $configuration->exec($statement);
        }
    } finally {
        $configuration->exec('SET foreign_key_checks = 1');
    }
}

/**
 * Removes the index_data rows of the dataset hosts, as before the first generation of a poller.
 */
function clearIndexData(PDO $storage): void
{
    $storage->exec('DELETE FROM index_data WHERE host_id BETWEEN 90001 AND 199999');
}

function load(PDO $configuration, PDO $storage, string $size): void
{
    $datasetPath = __DIR__ . "/dataset-{$size}.sql";
    if (! is_file($datasetPath)) {
        throw new RuntimeException("Missing dataset: {$datasetPath}");
    }
    loadCentralPoller($configuration);
    removeDataset($configuration);
    clearIndexData($storage);
    $count = runSqlFile($configuration, $datasetPath);
    fwrite(STDERR, "{$count} statements run from {$datasetPath}\n");
}

/**
 * Builds a Centreon root that runs the code of $tree: copies of the tree entries, of the configuration files of this
 * repository (with a cache directory of its own, where the generated files land) and of its vendor directory, with an
 * autoloader dumped for the root, so that the classes come from the tree; links to everything else of this repository.
 *
 * Both compared codes run from such a root: the paths of the files PHP loads take memory, which must not differ
 * between them.
 *
 * @return string the root, to remove with removeTree()
 */
function prepareRoot(string $tree): string
{
    foreach (TREE_ENTRIES as $entry) {
        if (! file_exists($tree . '/' . $entry)) {
            throw new RuntimeException("No {$entry} in {$tree}");
        }
    }
    $projectRoot = dirname(__DIR__, 2);
    $root = sys_get_temp_dir() . '/cg-root-' . bin2hex(random_bytes(4));
    if (! mkdir($root)) {
        throw new RuntimeException("Cannot create {$root}");
    }
    foreach (scandir($projectRoot) ?: [] as $entry) {
        if (! in_array($entry, ['.', '..', 'vendor', ...TREE_ENTRIES], true)) {
            symlink($projectRoot . '/' . $entry, $root . '/' . $entry);
        }
    }
    foreach (TREE_ENTRIES as $entry) {
        copyTree($tree . '/' . $entry, $root . '/' . $entry);
    }
    copyTree($projectRoot . '/vendor', $root . '/vendor');
    // $centreon_path, read by the legacy code to load files, points to this repository: the root's own code instead.
    file_put_contents(
        $root . '/config/centreon.conf.php',
        str_replace($projectRoot, $root, (string) file_get_contents($projectRoot . '/config/centreon.conf.php')),
    );
    $settings = (string) file_get_contents($projectRoot . '/config/centreon.config.php');
    $settings = preg_replace(
        "/'_CENTREON_CACHEDIR_' => [^\n]*,/",
        "'_CENTREON_CACHEDIR_' => " . var_export($root . '/cache', true) . ',',
        $settings,
        1,
        $replaced,
    );
    if ($replaced !== 1) {
        throw new RuntimeException('No _CENTREON_CACHEDIR_ in config/centreon.config.php');
    }
    file_put_contents($root . '/config/centreon.config.php', $settings);
    mkdir($root . '/cache/symfony', 0777, true);

    run(['composer', 'dump-autoload', '--optimize', '--no-scripts', '--no-interaction', '--quiet', '--working-dir=' . $root]);

    return $root;
}

/**
 * @param list<string> $command
 */
function run(array $command): string
{
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot start ' . implode(' ', $command));
    }
    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0) {
        throw new RuntimeException(implode(' ', $command) . " exited with code {$exitCode}");
    }

    return $output;
}

function copyTree(string $source, string $target): void
{
    if (is_file($source)) {
        copy($source, $target);

        return;
    }
    if (! is_dir($target) && ! mkdir($target)) {
        throw new RuntimeException("Cannot create {$target}");
    }
    foreach (scandir($source) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $from = $source . '/' . $entry;
        if (is_link($from)) {
            symlink((string) readlink($from), $target . '/' . $entry);
        } elseif (is_dir($from)) {
            copyTree($from, $target . '/' . $entry);
        } else {
            copy($from, $target . '/' . $entry);
        }
    }
}

/**
 * Removes a root: its links are removed, never followed.
 */
function removeTree(string $path): void
{
    if (is_link($path) || ! is_dir($path)) {
        unlink($path);

        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeTree($path . '/' . $entry);
        }
    }
    rmdir($path);
}

/**
 * Generates the poller with the code of $root, in a process of its own, after removing the files of the previous
 * generation.
 *
 * @return array{seconds: float, peak_bytes: int, sql_statements: int}
 */
function generate(string $root): array
{
    $outputDir = generatedDir($root);
    if (is_dir($outputDir)) {
        removeTree($outputDir);
    }
    $output = run([PHP_BINARY, __DIR__ . '/generate.php', $root, (string) POLLER_ID]);
    $lines = array_values(array_filter(explode("\n", trim($output))));
    $measure = json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($measure) || ! is_dir($outputDir)) {
        throw new RuntimeException("The generation of {$root} wrote no measures or no files");
    }

    return [
        'seconds' => (float) $measure['seconds'],
        'peak_bytes' => (int) $measure['peak_bytes'],
        'sql_statements' => (int) $measure['sql_statements'],
    ];
}

function generatedDir(string $root): string
{
    $settings = (string) file_get_contents($root . '/config/centreon.config.php');
    if (preg_match("/'_CENTREON_CACHEDIR_' => '([^']*)'/", $settings, $matches) !== 1) {
        throw new RuntimeException("No literal _CENTREON_CACHEDIR_ in {$root}/config/centreon.config.php");
    }

    return $matches[1] . '/config';
}

/**
 * Copies the files of the last generation of $root, to compare them after the next ones.
 */
function keepGenerated(string $root, string $target): string
{
    if (is_dir($target)) {
        removeTree($target);
    }
    copyTree(generatedDir($root), $target);

    return $target;
}

/**
 * The objects of a generated file, normalized: comments and blank lines dropped, spaces collapsed, the lines of an
 * object sorted (Engine does not depend on their order), the unordered lists sorted, encrypted values masked (their
 * random initialization vector differs at every generation), the path of the root replaced. A JSON file (Broker) is
 * one object, its keys sorted.
 *
 * @return array{objects: list<string>, ordered: list<string>} ordered: the objects as written, to tell a change of
 *     order from a change of content
 */
function fileObjects(string $path, string $root): array
{
    // The files name each other by their path under the root: the same for every root.
    $content = str_replace($root, '<root>', (string) file_get_contents($path));
    $content = (string) preg_replace('/encrypt::[A-Za-z0-9+\/=]+/', 'encrypt::<masked>', $content);
    if (str_ends_with($path, '.json')) {
        $object = json_encode(sortKeys(json_decode($content, true, flags: JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR);

        return ['objects' => [$object], 'ordered' => [$object]];
    }
    $ordered = [];
    $current = null;
    foreach (explode("\n", $content) as $line) {
        $line = trim((string) preg_replace('/\s+/', ' ', $line));
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_starts_with($line, 'define ')) {
            $current = [$line];
        } elseif ($line === '}' && $current !== null) {
            $ordered[] = $current;
            $current = null;
        } elseif ($current !== null) {
            $current[] = $line;
        } else {
            $ordered[] = [$line];
        }
    }
    $objects = array_map(
        static fn (array $object): string => implode("\n", [$object[0], ...sortedLines(array_slice($object, 1), $object[0])]),
        $ordered,
    );
    sort($objects);

    return ['objects' => $objects, 'ordered' => array_map(static fn (array $object): string => implode("\n", $object), $ordered)];
}

/**
 * @param list<string> $lines the "key value" lines of an object
 *
 * @return list<string>
 */
function sortedLines(array $lines, string $definition): array
{
    $normalized = [];
    foreach ($lines as $line) {
        [$key, $value] = explode(' ', $line, 2) + [1 => ''];
        if (in_array($key, UNORDERED_LISTS, true) && str_contains($value, ',')) {
            $items = explode(',', $value);
            // The members of a service group are host,service pairs.
            if ($key === 'members' && $definition === 'define servicegroup {') {
                $items = array_map(static fn (array $pair): string => implode(',', $pair), array_chunk($items, 2));
            }
            sort($items);
            $line = $key . ' ' . implode(',', $items);
        }
        $normalized[] = $line;
    }
    sort($normalized);

    return $normalized;
}

function sortKeys(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }
    if (! array_is_list($value)) {
        ksort($value);
    }

    return array_map('sortKeys', $value);
}

/**
 * @return list<string> the paths of the files under $dir, relative to it
 */
function listFiles(string $dir): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $files[] = substr($file->getPathname(), strlen($dir) + 1);
    }
    sort($files);

    return $files;
}

/**
 * Compares two generations, file by file and object by object.
 *
 * @return array{
 *     files: int,
 *     objects: int,
 *     reordered: list<string>,
 *     differences: list<array{file: string, onlyBaseline: list<string>, onlyCurrent: list<string>}>
 * }
 */
function compareGenerations(string $baselineDir, string $baselineRoot, string $currentDir, string $currentRoot): array
{
    $files = array_unique([...listFiles($baselineDir), ...listFiles($currentDir)]);
    sort($files);
    $result = ['files' => count($files), 'objects' => 0, 'reordered' => [], 'differences' => []];
    foreach ($files as $file) {
        $baseline = is_file("{$baselineDir}/{$file}") ? fileObjects("{$baselineDir}/{$file}", $baselineRoot) : null;
        $current = is_file("{$currentDir}/{$file}") ? fileObjects("{$currentDir}/{$file}", $currentRoot) : null;
        if ($baseline === null || $current === null) {
            $result['differences'][] = [
                'file' => $file,
                'onlyBaseline' => $current === null ? ['(whole file)'] : [],
                'onlyCurrent' => $baseline === null ? ['(whole file)'] : [],
            ];

            continue;
        }
        $result['objects'] += count($current['objects']);
        $onlyBaseline = multisetDiff($baseline['objects'], $current['objects']);
        $onlyCurrent = multisetDiff($current['objects'], $baseline['objects']);
        if ($onlyBaseline === [] && $onlyCurrent === []) {
            if ($baseline['ordered'] !== $current['ordered']) {
                $result['reordered'][] = $file;
            }

            continue;
        }
        $result['differences'][] = ['file' => $file, 'onlyBaseline' => $onlyBaseline, 'onlyCurrent' => $onlyCurrent];
    }

    return $result;
}

/**
 * @param list<string> $left
 * @param list<string> $right
 *
 * @return list<string> the items of $left missing from $right, copies counted
 */
function multisetDiff(array $left, array $right): array
{
    $remaining = array_count_values($right);
    $missing = [];
    foreach ($left as $item) {
        if (($remaining[$item] ?? 0) > 0) {
            $remaining[$item]--;
        } else {
            $missing[] = $item;
        }
    }

    return $missing;
}

/**
 * @param list<array{seconds: float, peak_bytes: int, sql_statements: int}> $runs
 *
 * @return array{seconds: float, peak_bytes: int, sql_statements: int} the median of each measure
 */
function median(array $runs): array
{
    $median = [];
    foreach (['seconds', 'peak_bytes', 'sql_statements'] as $key) {
        $values = array_column($runs, $key);
        sort($values);
        $median[$key] = $values[intdiv(count($values), 2)];
    }

    return $median;
}

function duration(float $seconds): string
{
    return sprintf('%.1f s', $seconds);
}

function megabytes(int $bytes): string
{
    return sprintf('%.1f MB', $bytes / 1048576);
}

function change(float $before, float $after): string
{
    if ($before == 0.0) {
        return 'n/a';
    }

    return sprintf('%+.1f %%', ($after / $before - 1) * 100);
}

/**
 * @param array{seconds: float, peak_bytes: int, sql_statements: int} $baseline
 * @param array{seconds: float, peak_bytes: int, sql_statements: int} $current
 *
 * @return list<string> the measures this branch exceeds
 */
function performanceProblems(array $baseline, array $current): array
{
    $problems = [];
    if ($current['sql_statements'] > $baseline['sql_statements'] * ALLOWED_SQL_GROWTH) {
        $problems[] = sprintf(
            'sends %s SQL statements instead of %s (more than %d %% more)',
            number_format($current['sql_statements']),
            number_format($baseline['sql_statements']),
            round((ALLOWED_SQL_GROWTH - 1) * 100),
        );
    }
    if ($current['peak_bytes'] > $baseline['peak_bytes'] * ALLOWED_MEMORY_GROWTH) {
        $problems[] = sprintf(
            'uses %s of PHP memory instead of %s (more than %d %% more)',
            megabytes($current['peak_bytes']),
            megabytes($baseline['peak_bytes']),
            round((ALLOWED_MEMORY_GROWTH - 1) * 100),
        );
    }
    if ($current['seconds'] > $baseline['seconds'] * ALLOWED_SLOWDOWN) {
        $problems[] = sprintf(
            'takes %s instead of %s (more than %d %% slower)',
            duration($current['seconds']),
            duration($baseline['seconds']),
            round((ALLOWED_SLOWDOWN - 1) * 100),
        );
    }

    return $problems;
}

/**
 * @param array{files: int, objects: int, reordered: list<string>, differences: list<array{file: string,
 *     onlyBaseline: list<string>, onlyCurrent: list<string>}>} $comparison
 *
 * @return list<string> Markdown lines
 */
function describeComparison(array $comparison, string $baselineName): array
{
    $lines = [];
    if ($comparison['differences'] === []) {
        $lines[] = sprintf(
            'Same objects as %s: %d files, %s objects.',
            $baselineName,
            $comparison['files'],
            number_format($comparison['objects']),
        );
    } else {
        $lines[] = sprintf(
            '**Generated objects differ from %s** in %d files (`-` %s, `+` this branch):',
            $baselineName,
            count($comparison['differences']),
            $baselineName,
        );
        $lines[] = '';
        foreach ($comparison['differences'] as $difference) {
            $diffs = objectDiffs($difference['onlyBaseline'], $difference['onlyCurrent']);
            $lines[] = sprintf(
                '- `%s`: %d objects differ%s',
                $difference['file'],
                count($diffs),
                count($diffs) > SAMPLE_SIZE ? sprintf(', the first %d:', SAMPLE_SIZE) : ':',
            );
            $lines[] = '  ```diff';
            foreach (array_slice($diffs, 0, SAMPLE_SIZE) as $diff) {
                foreach ($diff as $diffLine) {
                    $lines[] = '  ' . cut($diffLine);
                }
            }
            $lines[] = '  ```';
        }
    }
    if ($comparison['reordered'] !== []) {
        $lines[] = '';
        $lines[] = 'Same objects in another order (not a failure: Engine does not depend on it): '
            . implode(', ', array_map(static fn (string $file): string => "`{$file}`", $comparison['reordered'])) . '.';
    }

    return $lines;
}

/**
 * Pairs the differing objects of both sides by their identity, and keeps the lines that differ: a changed object shows
 * its identity and its changed lines, an object of one side only shows in full.
 *
 * @param list<string> $onlyBaseline
 * @param list<string> $onlyCurrent
 *
 * @return list<list<string>> one list of diff lines per object
 */
function objectDiffs(array $onlyBaseline, array $onlyCurrent): array
{
    $currentByIdentity = [];
    foreach ($onlyCurrent as $object) {
        $currentByIdentity[objectIdentity($object)][] = $object;
    }
    $diffs = [];
    foreach ($onlyBaseline as $object) {
        $identity = objectIdentity($object);
        if (($currentByIdentity[$identity] ?? []) === []) {
            $diffs[] = array_map(static fn (string $line): string => '- ' . $line, explode("\n", $object));

            continue;
        }
        $match = (string) array_shift($currentByIdentity[$identity]);
        $before = explode("\n", $object);
        $after = explode("\n", $match);
        $diffs[] = [
            '  ' . str_replace("\n", ' ', $identity),
            ...array_map(static fn (string $line): string => '- ' . $line, array_values(array_diff($before, $after))),
            ...array_map(static fn (string $line): string => '+ ' . $line, array_values(array_diff($after, $before))),
        ];
    }
    foreach ($currentByIdentity as $objects) {
        foreach ($objects as $object) {
            $diffs[] = array_map(static fn (string $line): string => '+ ' . $line, explode("\n", $object));
        }
    }

    return $diffs;
}

/**
 * The definition line of an object and its name and id lines: what stays when its other lines change.
 */
function objectIdentity(string $object): string
{
    $lines = explode("\n", $object);
    $identity = [array_shift($lines)];
    foreach ($lines as $line) {
        $key = explode(' ', $line, 2)[0];
        if ($key === 'name' || $key === 'service_description' || str_ends_with($key, '_name') || str_ends_with($key, '_id')) {
            $identity[] = $line;
        }
    }

    return implode("\n", $identity);
}

function cut(string $line): string
{
    return mb_strlen($line) > LINE_LENGTH ? mb_substr($line, 0, LINE_LENGTH) . '…' : $line;
}

/**
 * @param list<string> $markdownLines
 */
function publish(string $title, array $markdownLines): void
{
    $markdown = "### {$title}\n\n" . implode("\n", $markdownLines) . "\n";
    $plainText = (string) preg_replace(['/^\s*```[a-z]*\s*\n/m', '/\*\*([^*]+)\*\*/', '/`([^`]+)`/'], ['', '$1', '$1'], $markdown);
    echo alignTables($plainText);
    $summary = getenv('GITHUB_STEP_SUMMARY');
    if (is_string($summary) && $summary !== '') {
        file_put_contents($summary, $markdown . "\n", FILE_APPEND);
    }
}

/**
 * Draws the Markdown tables of a text as aligned text tables, for the job log where Markdown is not rendered.
 */
function alignTables(string $text): string
{
    $output = [];
    $table = [];
    foreach ([...explode("\n", $text), ''] as $line) {
        if (str_starts_with($line, '|')) {
            $table[] = array_map('trim', explode('|', trim($line, '|')));

            continue;
        }
        if ($table !== []) {
            array_push($output, ...textTable($table));
            $table = [];
        }
        $output[] = $line;
    }
    array_pop($output);

    return implode("\n", $output);
}

/**
 * @param non-empty-list<list<string>> $rows the header, the Markdown separator row, then the data rows
 *
 * @return list<string>
 */
function textTable(array $rows): array
{
    $header = array_shift($rows);
    $alignments = array_map(static fn (string $cell): bool => str_ends_with($cell, ':'), array_shift($rows) ?? []);
    $widths = [];
    foreach ([$header, ...$rows] as $row) {
        foreach ($row as $index => $cell) {
            $widths[$index] = max($widths[$index] ?? 0, mb_strlen($cell));
        }
    }
    $border = '+' . implode('+', array_map(static fn (int $width): string => str_repeat('-', $width + 2), $widths)) . '+';
    $format = static function (array $row, bool $isHeader) use ($widths, $alignments): string {
        $cells = [];
        foreach ($widths as $index => $width) {
            $cell = $row[$index] ?? '';
            $padding = str_repeat(' ', $width - mb_strlen($cell));
            $cells[] = ! $isHeader && ($alignments[$index] ?? false) ? $padding . $cell : $cell . $padding;
        }

        return '| ' . implode(' | ', $cells) . ' |';
    };

    return [
        $border,
        $format($header, true),
        $border,
        ...array_map(static fn (array $row): string => $format($row, false), $rows),
        $border,
    ];
}

/**
 * @return array{tree: string, current: string, ref: string, commit: string}|null
 */
function baselineOptions(array $arguments): ?array
{
    $options = [];
    for ($index = 3; $index < count($arguments); $index += 2) {
        $name = $arguments[$index];
        if (! in_array($name, ['--baseline', '--current', '--baseline-ref', '--baseline-commit'], true)
            || ! isset($arguments[$index + 1])
        ) {
            throw new InvalidArgumentException("Unknown option or missing value: {$name}");
        }
        $options[$name] = $arguments[$index + 1];
    }
    if (! isset($options['--baseline'])) {
        if ($options !== []) {
            throw new InvalidArgumentException('--current, --baseline-ref and --baseline-commit need --baseline');
        }

        return null;
    }
    if (! isset($options['--current'])) {
        throw new InvalidArgumentException('--baseline needs --current: both codes run from a root built the same way');
    }

    return [
        'tree' => $options['--baseline'],
        'current' => $options['--current'],
        'ref' => $options['--baseline-ref'] ?? 'the baseline',
        'commit' => $options['--baseline-commit'] ?? '',
    ];
}

/**
 * Without a baseline: generates the poller twice with the code of this repository, in place.
 */
function checkAlone(PDO $storage): int
{
    $projectRoot = dirname(__DIR__, 2);
    clearIndexData($storage);
    $first = generate($projectRoot);
    $firstDir = sys_get_temp_dir() . '/cg-first-' . bin2hex(random_bytes(4));
    keepGenerated($projectRoot, $firstDir);
    $second = generate($projectRoot);
    $comparison = compareGenerations($firstDir, $projectRoot, generatedDir($projectRoot), $projectRoot);
    removeTree($firstDir);

    $lines = [
        '| Generation | Time | PHP peak memory | SQL statements |',
        '| --- | ---: | ---: | ---: |',
        sprintf('| first (empty index_data) | %s | %s | %s |', duration($first['seconds']), megabytes($first['peak_bytes']), number_format($first['sql_statements'])),
        sprintf('| second | %s | %s | %s |', duration($second['seconds']), megabytes($second['peak_bytes']), number_format($second['sql_statements'])),
        '',
        ...describeComparison($comparison, 'the first generation'),
    ];
    publish('Configuration generation on dataset S', $lines);

    return $comparison['differences'] === [] ? EXIT_IDENTICAL : EXIT_DIFFERENT;
}

/**
 * With a baseline: compares the generated objects, then the measures of both codes.
 *
 * @param array{tree: string, current: string, ref: string, commit: string} $baseline
 */
function compareWithBaseline(PDO $storage, array $baseline): int
{
    $roots = [];
    $keptDirs = [];
    try {
        $roots = ['baseline' => prepareRoot($baseline['tree']), 'current' => prepareRoot($baseline['current'])];
        $baselineName = $baseline['ref'];

        // First generations, from an empty index_data as on a new poller: their files are the ones compared.
        $first = [];
        foreach ($roots as $code => $root) {
            clearIndexData($storage);
            $first[$code] = generate($root);
            $keptDirs[$code] = sys_get_temp_dir() . "/cg-{$code}-" . bin2hex(random_bytes(4));
            keepGenerated($root, $keptDirs[$code]);
        }
        $comparison = compareGenerations($keptDirs['baseline'], $roots['baseline'], $keptDirs['current'], $roots['current']);

        $runs = ['baseline' => [], 'current' => []];
        for ($round = 0; $round < COMPARISON_RUNS; $round++) {
            $order = $round % 2 === 0 ? ['baseline', 'current'] : ['current', 'baseline'];
            foreach ($order as $code) {
                $runs[$code][] = generate($roots[$code]);
            }
            fwrite(STDERR, sprintf(
                "Run %d/%d: %s %s, this branch %s\n",
                $round + 1,
                COMPARISON_RUNS,
                $baselineName,
                duration($runs['baseline'][$round]['seconds']),
                duration($runs['current'][$round]['seconds']),
            ));
        }
        $medians = ['baseline' => median($runs['baseline']), 'current' => median($runs['current'])];
        $problems = performanceProblems($medians['baseline'], $medians['current']);

        $source = $baseline['commit'] === ''
            ? $baselineName
            : sprintf('%s (%s)', $baselineName, substr($baseline['commit'], 0, 10));
        $lines = [
            "Baseline: the code of {$source}, run on the same machine and database as this branch. Median of "
                . COMPARISON_RUNS . ' generations each, alternately, after a first one each from an empty index_data.',
            '',
            "| Measure | {$baselineName} | This branch | Change |",
            '| --- | ---: | ---: | ---: |',
            sprintf('| Time | %s | %s | %s |', duration($medians['baseline']['seconds']), duration($medians['current']['seconds']), change($medians['baseline']['seconds'], $medians['current']['seconds'])),
            sprintf('| PHP peak memory | %s | %s | %s |', megabytes($medians['baseline']['peak_bytes']), megabytes($medians['current']['peak_bytes']), change($medians['baseline']['peak_bytes'], $medians['current']['peak_bytes'])),
            sprintf('| SQL statements | %s | %s | %s |', number_format($medians['baseline']['sql_statements']), number_format($medians['current']['sql_statements']), change($medians['baseline']['sql_statements'], $medians['current']['sql_statements'])),
            sprintf('| First generation (empty index_data) | %s | %s | %s |', duration($first['baseline']['seconds']), duration($first['current']['seconds']), change($first['baseline']['seconds'], $first['current']['seconds'])),
            '',
            ...describeComparison($comparison, $baselineName),
            '',
        ];
        if ($problems !== []) {
            $lines[] = '**This branch:**';
            foreach ($problems as $problem) {
                $lines[] = "- {$problem}";
            }
            $lines[] = '';
        }
        $lines[] = sprintf(
            'Fails when the generated objects differ, or when this branch sends more than %d %% more SQL statements, '
                . 'uses more than %d %% more PHP memory, or is more than %d %% slower.',
            round((ALLOWED_SQL_GROWTH - 1) * 100),
            round((ALLOWED_MEMORY_GROWTH - 1) * 100),
            round((ALLOWED_SLOWDOWN - 1) * 100),
        );
        publish("Configuration generation on dataset S, compared with {$baselineName}", $lines);

        return $comparison['differences'] === [] && $problems === [] ? EXIT_IDENTICAL : EXIT_DIFFERENT;
    } finally {
        foreach ([...$roots, ...$keptDirs] as $dir) {
            removeTree($dir);
        }
    }
}

function scenarios(PDO $configuration, PDO $storage, string $size, ?array $baseline): int
{
    load($configuration, $storage, $size);
    $exitCode = $baseline === null ? checkAlone($storage) : compareWithBaseline($storage, $baseline);
    $runUrl = getenv('GITHUB_SERVER_URL') . '/' . getenv('GITHUB_REPOSITORY') . '/actions/runs/' . getenv('GITHUB_RUN_ID');
    if (getenv('GITHUB_RUN_ID') !== false) {
        echo "The same report, with rendered tables, is in the summary of the workflow run: {$runUrl}\n";
    }

    return $exitCode;
}

$usage = 'Usage: php qualify.php load <size> | scenarios <size> [--baseline <code tree> --current <code tree> '
    . "[--baseline-ref <branch>] [--baseline-commit <sha>]]\n";
try {
    // Loaded at the top level: centreon.config.php defines $conf_centreon in the scope that includes it.
    $configFile = dirname(__DIR__, 2) . '/config/centreon.config.php';
    if (! is_file($configFile)) {
        throw new RuntimeException("Missing Centreon configuration: {$configFile}");
    }
    require_once $configFile;
    if (! isset($conf_centreon) || ! is_array($conf_centreon)) {
        throw new RuntimeException('Missing database settings in ' . _CENTREON_ETC_ . '/centreon.conf.php');
    }

    $exitCode = match ($argv[1] ?? '') {
        'load' => isset($argv[2]) ? (static function () use ($conf_centreon, $argv): int {
            load(connect($conf_centreon, 'db'), connect($conf_centreon, 'dbcstg'), $argv[2]);

            return EXIT_IDENTICAL;
        })() : null,
        'scenarios' => isset($argv[2])
            ? scenarios(connect($conf_centreon, 'db'), connect($conf_centreon, 'dbcstg'), $argv[2], baselineOptions($argv))
            : null,
        default => null,
    };
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");

    exit(EXIT_ERROR);
}
if ($exitCode === null) {
    fwrite(STDERR, $usage);

    exit(EXIT_ERROR);
}

exit($exitCode);
