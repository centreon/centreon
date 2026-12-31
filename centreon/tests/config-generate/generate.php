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
 * Generates the configuration files of one poller with the code of a Centreon root, as the "Export configuration"
 * page does without moving them, and prints its measures as one JSON line on stdout.
 *
 * Usage: php generate.php <Centreon root> <poller id>
 *
 * Run by qualify.php, in a process of its own per generation: the root is not this file's one, so that the code of
 * another branch can be measured with the same script. The files land in <_CENTREON_CACHEDIR_>/config of the root.
 *
 * SQL statements: the Questions counter of the server, read before and after the generation. It counts every client:
 * the count is exact only on a database that nothing else uses, such as the CI one.
 */

[, $root, $pollerId] = $argv + [null, null, null];
if ($root === null || $pollerId === null || ! is_file($root . '/config/centreon.config.php')) {
    fwrite(STDERR, "Usage: php generate.php <Centreon root> <poller id>\n");

    exit(2);
}

require_once $root . '/config/centreon.config.php';

$monitor = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s', hostCentreon, (int) port, db),
    user,
    password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);
$questions = static fn (): int => (int) $monitor
    ->query("SHOW GLOBAL STATUS LIKE 'Questions'")
    ->fetch(PDO::FETCH_NUM)[1];

require_once $root . '/config/bootstrap.php';
require_once $root . '/bootstrap.php';
require_once $root . '/www/include/configuration/configGenerate/DB-Func.php';
require_once $root . '/www/include/configuration/configGenerate/common-Func.php';
require_once $root . '/www/class/config-generate/generate.class.php';

global $dependencyInjector;

$questionsBefore = $questions();
$start = hrtime(true);
$generate = new Generate($dependencyInjector);
$generate->configPollerFromId((int) $pollerId, 'qualify');
$seconds = (hrtime(true) - $start) / 1e9;
// Minus the statement that reads the counter after the generation.
$sqlStatements = $questions() - $questionsBefore - 1;

echo json_encode([
    'seconds' => $seconds,
    'peak_bytes' => memory_get_peak_usage(),
    'sql_statements' => $sqlStatements,
], JSON_THROW_ON_ERROR) . "\n";
