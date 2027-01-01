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

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../class/centreonAuth.class.php';

use Adaptation\Log\LoggerUpgrade;
use App\Shared\Infrastructure\Database\DatabaseTLSResolver;
use App\Upgrade\Infrastructure\Console\UpdatePlatformToVersionConsoleCommand;
use App\Upgrade\Infrastructure\Logging\UpgradeRunIdProcessor;
use Centreon\Domain\VersionHelper;
use CentreonLegacy\Core\Migration\MigrationLauncher;
use CentreonLegacy\Core\Process\PhpConsole;
use Composer\InstalledVersions;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessExceptionInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Yaml\Yaml;

/**
 * Logs this request of the upgrade wizard, and the processes it starts, under the run the wizard started.
 */
function adoptUpgradeRunId(): void
{
    if (isset($_SESSION['UPGRADE_RUN_ID']) && is_string($_SESSION['UPGRADE_RUN_ID'])) {
        UpgradeRunIdProcessor::adopt($_SESSION['UPGRADE_RUN_ID']);
    }
}

/**
 * Checks if line is sql comment
 *
 * @param string $str
 * @return bool
 */
function isSqlComment($str)
{
    return (bool) (str_starts_with(trim($str), '--'));
}

/**
 * Get template
 *
 * @param string $dir directory of templates
 * @return Smarty
 */
function getTemplate($dir)
{
    $libDir = __DIR__ . '/../../../GPL_LIB';

    $template = new SmartyBC();
    $template->setTemplateDir($dir);
    $template->setCompileDir($libDir . '/SmartyCache/compile');
    $template->setConfigDir($libDir . '/SmartyCache/config');
    $template->setCacheDir($libDir . '/SmartyCache/cache');
    $template->addPluginsDir($libDir . '/smarty-plugins');
    $template->loadPlugin('smarty_function_eval');
    $template->setForceCompile(true);
    $template->setAutoLiteral(false);

    return $template;
}

/**
 * Connect to database with user root
 *
 * @return mixed
 */
function myConnect()
{
    $user = 'root';
    if (! empty($_SESSION['root_user'])) {
        $user = $_SESSION['root_user'];
    }
    $pass = '';
    if (! empty($_SESSION['root_password'])) {
        $pass = $_SESSION['root_password'];
    }
    $host = 'localhost';
    if (isset($_SESSION['ADDRESS']) && $_SESSION['ADDRESS']) {
        $host = $_SESSION['ADDRESS'];
    }
    $port = '3306';
    if (isset($_SESSION['DB_PORT']) && $_SESSION['DB_PORT']) {
        $port = $_SESSION['DB_PORT'];
    }

    return new PDO('mysql:host=' . $host . ';port=' . $port, $user, $pass, DatabaseTLSResolver::getTLSOptions());
}

/**
 * Replace macros
 *
 * @param string $query
 * @param mixed $macros
 * @return string
 */
function replaceInstallationMacros($query, $macros = [])
{
    while (preg_match('/@([a-zA-Z0-9_]+)@/', $query, $matches)) {
        $macroValue = '';
        if ($matches[1] == 'MAILER') {
            $macroValue = '-MAILER-';
        } elseif (isset($macros[$matches[1]])) {
            $macroValue = $macros[$matches[1]];
        } elseif (isset($_SESSION[$matches[1]])) {
            $macroValue = $_SESSION[$matches[1]];
        }

        $query = preg_replace('/@' . $matches[1] . '@/', $macroValue, $query);
    }

    $query = str_replace('-MAILER-', '@MAILER@', $query);

    return $query;
}

/**
 * Split queries
 *
 * @param string $file
 * @param string $delimiter
 * @param CentreonDB $connector
 * @param string $tmpFile | $tmpFile will store the number of executed queries sql script
 * @param mixed $macros
 * @return string | returns "0" if everything is ok, or returns error message
 */
function splitQueries($file, $delimiter = ';', $connector = null, $tmpFile = '', $macros = [])
{
    if (is_null($connector)) {
        $connector = myConnect();
    }

    set_time_limit(0);
    $count = 0;
    $start = 0;
    $fileName = basename($file);
    if ($tmpFile != '' && is_file($tmpFile)) {
        $start = file_get_contents($tmpFile);
    }
    if (is_file($file) === true) {
        $file = fopen($file, 'r');
        if (is_resource($file) === true) {
            $query = [];
            $line = 0;
            while (feof($file) === false) {
                $line++;
                $currentLine = fgets($file);
                if (isSqlComment($currentLine) == false) {
                    $query[] = $currentLine;
                }
                if (preg_match('~' . preg_quote($delimiter, '~') . '\s*$~iS', end($query)) === 1) {
                    $query = trim(implode('', $query));
                    $query = replaceInstallationMacros($query, $macros);
                    $count++;
                    if ($count > $start) {
                        try {
                            $result = $connector->query($query);
                            if (! $result) {
                                throw new Exception('Cannot execute query : ' . $query);
                            }
                        } catch (Exception $e) {
                            return "{$fileName} Line {$line}:" . $e->getMessage();
                        }
                        while (ob_get_level() > 0) {
                            ob_end_flush();
                        }
                        flush();
                        if ($tmpFile != '') {
                            file_put_contents($tmpFile, $count);
                        }
                    }
                }
                if (is_string($query) === true) {
                    $query = [];
                }
            }
            fclose($file);

            return '0';
        }
    }

    return _('File not found');
}

/**
 * Exit process
 *
 * @param string $id | name of the process
 * @param int $result | 0 = ok, 1 = nok
 * @param string $msg | error message
 */
function exitProcess($id, $result, $msg)
{
    $msg = str_replace('"', '\"', $msg);
    $msg = str_replace('\\', '\\\\', $msg);

    echo '{
        "id" : "' . $id . '",
        "result" : "' . $result . '",
        "msg" : "' . $msg . '"
        }';

    exit;
}

/**
 * @return string|null the error message, null on success
 */
function runDatabaseMigrations(): ?string
{
    try {
        (new MigrationLauncher())->migrate();
    } catch (Throwable $exception) {
        // MigrationLauncher already logs the failures the console reports.
        if (! $exception instanceof RuntimeException || $exception instanceof ProcessExceptionInterface) {
            LoggerUpgrade::create()->error(
                InstalledVersions::getRootPackage()['pretty_version'],
                'Running the Centreon Web migrations failed',
                $exception
            );
        }

        return $exception->getMessage();
    }

    return null;
}

/**
 * @return string the version the update reaches, falling back to $lastLegacyVersion
 */
function getUpgradeTargetVersion(string $lastLegacyVersion): string
{
    try {
        $process = PhpConsole::process(['bin/console.new', 'centreon:upgrade:target-version']);
        // First new-kernel call after the packages upgrade: a cold cache warmup, kept under Apache's ProxyTimeout (300 s).
        $process->setTimeout(240);
        $process->run();
        $version = trim($process->getOutput());
        if ($process->isSuccessful() && preg_match('/^\d+\.\d+\.\d+$/D', $version) === 1) {
            return $version;
        }
        $failure = $process->isSuccessful()
            ? new RuntimeException(sprintf('Unexpected target version output: "%s"', $process->getOutput()))
            : new ProcessFailedException($process);
    } catch (Throwable $exception) {
        $failure = $exception;
    }
    LoggerUpgrade::create()->warning(
        $lastLegacyVersion,
        'The target version could not be read from the new kernel: the version of the legacy scripts is announced',
        $failure
    );

    return $lastLegacyVersion;
}

/**
 * @throws RuntimeException with the reason the update to $version failed
 *
 * @return string the next update, empty after the last one
 */
function runPlatformUpdateTo(string $version): string
{
    $output = runUpgradeConsole(['centreon:upgrade:update-to', '--', $version]);
    // A legacy script may print to the same output.
    foreach (array_reverse(preg_split('/\R/', $output) ?: []) as $line) {
        if (str_starts_with($line, UpdatePlatformToVersionConsoleCommand::NEXT_PREFIX)) {
            return mb_substr($line, mb_strlen(UpdatePlatformToVersionConsoleCommand::NEXT_PREFIX));
        }
    }

    throw new RuntimeException(sprintf('Unexpected output: "%s"', $output));
}

/**
 * @throws RuntimeException with the reason the install directory could not be backed up or removed
 */
function finishPlatformUpdate(): void
{
    runUpgradeConsole(['centreon:upgrade:finish']);
}

/**
 * @param list<string> $arguments
 *
 * @throws RuntimeException with the reason reported by the console
 */
function runUpgradeConsole(array $arguments): string
{
    // A wide terminal keeps the rendered exception message on a single line.
    $environment = ['COLUMNS' => '1000'];
    // Symfony Process strips it under FPM; update scripts read it.
    if (isset($_SERVER['SERVER_ADDR'])) {
        $environment['SERVER_ADDR'] = $_SERVER['SERVER_ADDR'];
    }
    $process = PhpConsole::process(['bin/console.new', '--no-interaction', ...$arguments], $environment);
    $process->setTimeout(null);
    $process->run();

    if (! $process->isSuccessful()) {
        // Log the console output: it may have failed before logging anything.
        LoggerUpgrade::create()->error(
            InstalledVersions::getRootPackage()['pretty_version'],
            sprintf('"%s" failed', $arguments[0]),
            new ProcessFailedException($process)
        );
        $reason = MigrationLauncher::extractFailureReason($process->getErrorOutput() . $process->getOutput());

        throw new RuntimeException($reason !== '' ? $reason : sprintf(
            'Exit code %s (%s): check "%s"',
            $process->getExitCode(),
            $process->getExitCodeText(),
            LoggerUpgrade::logFile()
        ));
    }

    return trim($process->getOutput());
}

/**
 * Exit upgrade process
 *
 * @param int $result | 0 = ok, 1 = nok
 * @param string $current
 * @param string $next
 * @param string $msg | error message
 * @return void
 */
function exitUpgradeProcess($result, $current, $next, $msg)
{
    echo json_encode(
        ['result' => (string) $result, 'current' => $current, 'next' => $next, 'msg' => $msg],
        JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
    );

    exit;
}

/**
 * Get param lines from file
 *
 * @param string $varPath
 * @param string $objectType
 * @return array
 */
function getParamLines($varPath, $objectType)
{
    $contents = '';
    if ($handle = opendir($varPath)) {
        while (false !== ($object = readdir($handle))) {
            if ($object == $objectType) {
                $contents = file_get_contents($varPath . '/' . $object);
            }
        }
        closedir($handle);
    }

    return explode("\n", $contents);
}

/**
 * Set session variables
 *
 * @param array $conf_centreon
 * @return void
 */
function setSessionVariables($conf_centreon)
{
    $_SESSION['INSTALL_DIR_CENTREON'] = $conf_centreon['centreon_dir'];
    $_SESSION['CENTREON_ETC'] = $conf_centreon['centreon_etc'];
    $_SESSION['BIN_MAIL'] = $conf_centreon['mail'];
    $_SESSION['BIN_RRDTOOL'] = $conf_centreon['rrdtool_dir'];
    $_SESSION['MONITORINGENGINE_USER'] = $conf_centreon['monitoring_user'];
    $_SESSION['MONITORINGENGINE_GROUP'] = $conf_centreon['monitoring_group'];
    $_SESSION['MONITORINGENGINE_ETC'] = $conf_centreon['monitoring_etc'];
    $_SESSION['MONITORINGENGINE_PLUGIN'] = $conf_centreon['plugin_dir'];
    $_SESSION['CENTREON_LOG'] = $conf_centreon['centreon_log'];
    $_SESSION['CENTREON_RRD_DIR'] = $conf_centreon['centreon_dir_rrd'];
    $_SESSION['MONITORING_BINARY'] = $conf_centreon['monitoring_binary'];
    $_SESSION['CENTREON_VARLIB'] = $conf_centreon['centreon_varlib'];
    $_SESSION['MONITORING_VAR_LOG'] = $conf_centreon['monitoring_varlog'];
    $_SESSION['CENTREON_ENGINE_CONNECTORS'] = $conf_centreon['centreon_engine_connectors'];
    $_SESSION['CENTREON_ENGINE_LIB'] = $conf_centreon['centreon_engine_lib'];
    $_SESSION['CENTREONPLUGINS'] = $conf_centreon['centreon_plugins'];
}

function getDatabaseVariable($db, $variable)
{
    $query = "SHOW VARIABLES LIKE '" . $variable . "'";
    $result = $db->query($query);

    $value = null;
    while ($row = $result->fetch()) {
        $value = $row['Value'];
    }
    $result->closeCursor();

    return $value;
}

/**
 * Get gorgone api credentials from configuration file
 *
 * @param string $gorgoneEtcPath
 * @return array{
 *     GORGONE_USER: string
 *     GORGONE_PASSWORD: string
 * }
 */
function getGorgoneApiCredentialMacros(string $gorgoneEtcPath): array
{
    $macros = [
        'GORGONE_USER' => 'centreon-gorgone',
        'GORGONE_PASSWORD' => '',
    ];

    $apiConfigurationFile = $gorgoneEtcPath . '/config.d/31-centreon-api.yaml';
    if (file_exists($apiConfigurationFile)) {
        $configuration = Yaml::parseFile($apiConfigurationFile);

        if (isset($configuration['gorgone']['tpapi'][0]['username'])) {
            $macros['GORGONE_USER'] = $configuration['gorgone']['tpapi'][0]['username'];
        }

        if (isset($configuration['gorgone']['tpapi'][0]['password'])) {
            $macros['GORGONE_PASSWORD'] = password_hash(
                $configuration['gorgone']['tpapi'][0]['password'],
                CentreonAuth::PASSWORD_HASH_ALGORITHM
            );
        }
    }

    return $macros;
}

/**
 * Check PHP version and throws exception if prerequisite is not respected
 *
 * @param PDO $db
 * @throws Exception
 */
function checkPhpPrerequisite(): void
{
    $currentPhpMajorVersion = VersionHelper::regularizeDepthVersion(PHP_VERSION, 1);

    if (! VersionHelper::compare($currentPhpMajorVersion, _CENTREON_PHP_VERSION_, VersionHelper::EQUAL)) {
        throw new Exception(
            sprintf(
                _('Please install PHP version %s instead of %s.'),
                _CENTREON_PHP_VERSION_,
                PHP_VERSION,
            ),
        );
    }
}

/**
 * Check MariaDB version and throws exception if prerequisite is not respected
 *
 * @param PDO $db
 * @throws Exception
 */
function checkMariaDBPrerequisite(PDO $db): void
{
    $currentMariaDBVersion = getMariaDBVersion($db);

    if ($currentMariaDBVersion !== null) {
        $currentMariaDBMajorVersion = VersionHelper::regularizeDepthVersion($currentMariaDBVersion, 1);
        if (VersionHelper::compare($currentMariaDBMajorVersion, _CENTREON_MARIA_DB_MIN_VERSION_, VersionHelper::LT)) {
            throw new Exception(
                sprintf(
                    _('Please install MariaDB version %s instead of %s.'),
                    _CENTREON_MARIA_DB_MIN_VERSION_,
                    $currentMariaDBVersion,
                ),
            );
        }
    }
}

/**
 * Get MariaDB version
 * Returns nulls if not found or if MySQL is installed
 *
 * @return string|null
 */
function getMariaDBVersion(PDO $db): ?string
{
    $version = null;
    $dbmsName = null;

    $statement = $db->query("SHOW VARIABLES WHERE Variable_name IN ('version', 'version_comment')");
    while ($row = $statement->fetch()) {
        if ($row['Variable_name'] === 'version') {
            $version = $row['Value'];
        } elseif ($row['Variable_name'] === 'version_comment') {
            $dbmsName = $row['Value'];
        }
    }

    if (str_contains($dbmsName, 'MariaDB') && $version !== null) {
        return $version;
    }

    return null;
}
