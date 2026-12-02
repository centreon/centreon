<?php

declare(strict_types=1);

use App\Shared\Infrastructure\Symfony\Kernel;
use App\Upgrade\Infrastructure\Legacy\WebUpgrade;
use CentreonLegacy\Core\Install\Deployment;
use CentreonLegacy\Core\Install\DeploymentForms;
use CentreonLegacy\Core\Install\Step\Step1;
use CentreonLegacy\Core\Install\Step\Step2;
use CentreonLegacy\Core\Install\Step\Step6;

require dirname(__DIR__) . '/src/CentreonLegacy/Core/Install/Deployment.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; object-src 'none'");
ini_set('display_errors', '0');
session_name('CENTREON_SETUP');
session_start([
    'use_strict_mode' => 1, 'cookie_httponly' => true, 'cookie_samesite' => 'Strict',
    'cookie_secure' => ! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'cookie_path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/',
]);

$install = __DIR__ . '/install';
$packagePending = is_file($install . '/install.conf.php');
if ($packagePending) {
    require $install . '/install.conf.php';
    $directory = $conf_centreon['centreon_varlib'] . '/deployment';
} elseif (isset($_SESSION['directory'], $_SESSION['run'])) {
    $directory = $_SESSION['directory'];
} else {
    http_response_code(404);
    exit;
}
$action = $_POST['action'] ?? '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (! in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}
if ($isPost && (! in_array(strtolower(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]),
    ['application/x-www-form-urlencoded', 'multipart/form-data'], true) || $_FILES !== [])) {
    http_response_code(415);
    exit;
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
if ($isPost && (! is_string($_POST['csrf'] ?? null) || ! hash_equals($_SESSION['csrf'], $_POST['csrf']))) {
    http_response_code(403);
    exit;
}

$view = dirname(__DIR__) . '/src/CentreonLegacy/Core/Install/deployment-view.php';
$errors = [];
$fields = [];
$step = 'error';
$state = [];
$submitted = [];
$checks = [];
$extensions = [];
$summary = [];
$vaultAvailable = false;
$interrupted = false;
$observedVersion = null;
$redirect = static function (): never {
    header('Location: deployment.php', true, 303);
    exit;
};

try {
    if (! $packagePending && ! is_file($directory . '/state.json')) {
        http_response_code(404);
        exit;
    }
    $deployment = is_file($directory . '/state.json') ? new Deployment($directory, ! $isPost) : null;
    $state = $deployment?->read('state');
    if ($packagePending && ($state === null || $state['step'] === 'done')) {
        if ($isPost) {
            http_response_code(409);
            exit;
        }
        // Recheck the package and state under the writer lock, also on concurrent first visits.
        unset($deployment);
        $deployment = new Deployment($directory);
        clearstatcache();
        if (! is_file($install . '/install.conf.php')) {
            $redirect();
        }
        $state = $deployment->start($install, $conf_centreon['centreon_etc'] . '/centreon.conf.php');
    }
    if (! $packagePending && ($_SESSION['run'] !== ($state['id'] ?? null))) {
        http_response_code(404);
        exit;
    }
    if (($_SESSION['run'] ?? null) !== $state['id']) {
        if ($isPost) {
            http_response_code(409);
            exit;
        }
        $_SESSION['run'] = $state['id'];
        $_SESSION['directory'] = $directory;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    $step = $state['step'];
    $timeline = $deployment->read('progress', []);
    if (! $isPost && (in_array('running', $state['operations'], true) || ($state['finalization'] ?? '') === 'running')) {
        $interrupted = ! $deployment->writerActive();
        if ($interrupted) {
            // The writer may have committed between the first read and the lock probe.
            $state = $deployment->read('state');
            $step = $state['step'];
            $interrupted = in_array('running', $state['operations'], true) || ($state['finalization'] ?? '') === 'running';
        }
    }
    if (! $isPost && ($_GET['status'] ?? '') === '1') {
        header('Content-Type: application/json');
        echo json_encode(['operations' => $state['operations'], 'progress' => $timeline, 'step' => $step]);
        exit;
    }
    if ($isPost && (! is_string($_POST['revision'] ?? null) || $_POST['revision'] !== (string) $state['revision'])) {
        http_response_code(409);
        $errors['_'] = 'This page has changed. Reload to see the latest step.';
        $isPost = false;
    }
    if (! $isPost && ($interrupted || in_array('failed', $state['operations'], true) || ($state['finalization'] ?? '') === 'failed')) {
        try {
            // A migration can commit a version before a later step fails.
            require_once dirname(__DIR__) . '/bootstrap.php';
            $observedVersion = $dependencyInjector['configuration_db']->query(
                "SELECT value FROM informations WHERE `key` = 'version'"
            )->fetchColumn() ?: null;
        } catch (Throwable) {
            $observedVersion = null;
        }
    }
    if ($step === 'done' || ! $packagePending) {
        if ($step !== 'done') {
            $errors['_'] = 'The installation files are unavailable. Check the deployment log and the installed version.';
        }
        require $view;
        exit;
    }
    if ($isPost && $action === 'back' && in_array($step, ['checks', 'engine', 'broker', 'admin', 'database', 'vault', 'review'], true)) {
        if ($state['editing'] && (! $state['vault'] || ! empty($state['vaultValidated']))) {
            $state['step'] = 'review';
            $state['editing'] = false;
        } else {
            Deployment::move($state, -1);
        }

        $deployment->save($state);
        $redirect();
    }
    if ($step === 'welcome' && (! $isPost || $action === 'next')) {
        if ($isPost) {
            Deployment::move($state, 1);
            $deployment->save($state);
            $redirect();
        }
        require $view;
        exit;
    }
    if ($step === 'checks' && ! is_file(dirname(__DIR__) . '/vendor/autoload.php')) {
        $checks['Composer dependencies'] = false;
        require $view;
        exit;
    }
    define('CENTREON_DEPLOYMENT_DIR', $directory);
    $upgrade = $state['mode'] === 'upgrade';
    if ($upgrade) {
        require_once dirname(__DIR__) . '/vendor/autoload.php';
        require_once dirname(__DIR__) . '/config.new/bootstrap.php';
    }
    require_once dirname(__DIR__) . '/bootstrap.php';
    require_once $install . '/steps/functions.php';
    $forms = new DeploymentForms($dependencyInjector, $install . '/steps/process');
    if ($step === 'checks') {
        try {
            checkPhpPrerequisite();
            $checks['PHP ' . PHP_VERSION] = true;
        } catch (Exception $exception) {
            $checks[$exception->getMessage()] = false;
        }
        $checks[__DIR__ . ' (remove installation directory)'] = is_writable(__DIR__);
        $archive = _CENTREON_VARLIB_ . '/installs';
        $checks[$archive] = is_dir($archive) ? is_writable($archive) : (! $upgrade && is_writable(dirname($archive)));
        if (! $upgrade) {
            $contextFile = '/etc/centreon-engine/engine-context.json';
            $checks[$contextFile] = is_readable($contextFile) && (filesize($contextFile) > 0 || is_writable($contextFile));
        }
        $libs = (new Step2($dependencyInjector))->getPhpLib();
        foreach ($libs['loaded'] as $name => $value) {
            $checks[$name] = true;
        }
        foreach ($libs['unloaded'] as $name => $value) {
            $checks[$name] = false;
        }
    }
    $fields = $forms->fields($step);
    if ($step === 'database' || $step === 'vault' || ($step === 'review' && $state['vault'])) {
        $vaultAvailable = ($forms->process('getFeatureFlags')['vault'] ?? false) === true;
    }
    if ($step === 'extensions') {
        $extensions = $forms->extensions();
    }
    if ($step === 'review' && ! $upgrade) {
        foreach (array_intersect(Deployment::route($state), ['engine', 'broker', 'admin', 'database', 'vault']) as $section) {
            $summary[$section] = array_filter($forms->fields($section), static fn ($field) => $field['type'] !== 'password');
        }
    }
    if ($isPost) {
        if ($action === 'edit' && $step === 'review' && is_string($_GET['section'] ?? null) && isset($summary[$_GET['section']])) {
            $state['step'] = $_GET['section'];
            $state['editing'] = true;
        } elseif ($action === 'next' && $step === 'checks') {
            if (in_array(false, $checks, true)) {
                $errors['_'] = 'Resolve the missing prerequisites and check again.';
            } else {
                if ($upgrade) {
                    $kernel = new Kernel($_SERVER['APP_ENV'], false);
                    $kernel->boot();
                    $state['versions'] = $kernel->getContainer()->get(WebUpgrade::class)->preview();
                } else {
                    (new Step1($dependencyInjector))->setConfiguration();
                }
                Deployment::move($state, 1);
            }
        } elseif ($action === 'next' && $fields !== []) {
            $submitted = $_POST['fields'] ?? [];
            if (! is_array($submitted)) {
                throw new InvalidArgumentException('Enter the requested text values.');
            }
            $errors = $step === 'vault' && ! $vaultAvailable
                ? ['_' => 'Vault is unavailable. Go back to the database settings.']
                : $forms->validate($step, $submitted, $vaultAvailable);
            if ($errors === []) {
                if ($step === 'database') {
                    $state['vaultValidated'] = false;
                    $state['vault'] = $vaultAvailable && ($submitted['use_vault'] ?? '') === '1';
                }
                if ($step === 'vault') {
                    $state['vaultValidated'] = true;
                }
                Deployment::move($state, 1);
            }
        } elseif ($action === 'start' && $step === 'review' && (! $state['vault'] || ($vaultAvailable && ! empty($state['vaultValidated'])))) {
            if (! $upgrade) {
                if (is_file(_CENTREON_ETC_ . '/centreon.conf.php')) {
                    throw new RuntimeException('An installation already exists.');
                }
                $dependencyInjector['filesystem']->dumpFile(_CENTREON_VARLIB_ . '/installs/.web-installing', $state['id']);
            }
            $state['startedAt'] = microtime(true);
            Deployment::move($state, 1);
        } elseif (in_array($action, ['run', 'retry'], true) && $step === 'execute') {
            $operations = Deployment::operations($state);
            $retry = array_search('retryable', $state['operations'], true);
            if ($retry !== false) {
                if ($action !== 'retry') {
                    throw new InvalidArgumentException('Confirm the retry.');
                }
                unset($state['operations'][$retry], $state['reason']);
            } elseif ($action === 'retry') {
                throw new InvalidArgumentException('There is no operation to retry.');
            }
            $remaining = array_diff_key($operations, $state['operations']);
            if ($remaining === [] || in_array('running', $state['operations'], true)
                || in_array('failed', $state['operations'], true)) {
                throw new InvalidArgumentException('Verify the recorded operation before continuing.');
            }
            $operation = array_key_first($remaining);
            $state['operations'][$operation] = 'running';
            $deployment->save($state);
            ignore_user_abort(true);
            session_write_close();
            try {
                if ($upgrade) {
                    $kernel = new Kernel($_SERVER['APP_ENV'], false);
                    $kernel->boot();
                    $service = $kernel->getContainer()->get(WebUpgrade::class);
                    $version = $service->run($operation, $state, static function (string $key, string $status) use ($deployment, &$timeline): void {
                        $timeline[$key] = $status;
                        $deployment->write('progress', $timeline);
                    });
                    if ($version !== null) {
                        $state['version'] = $version;
                    }
                } else {
                    $result = $forms->process($operation);
                    if (isset($result['precondition'])) {
                        $state['reason'] = $result['precondition'];
                        $state['operations'][$operation] = 'retryable';
                        throw new RuntimeException('An installation prerequisite failed before any write.');
                    }
                    if (($result['result'] ?? null) !== 0) {
                        throw new RuntimeException('Installation operation failed.');
                    }
                }
                $state['operations'][$operation] = 'completed';
                if (count($remaining) === 1) {
                    if (! $upgrade) {
                        $deployment->write('database', null);
                        $deployment->write('admin', null);
                    }
                    Deployment::move($state, 1);
                }
            } catch (\App\Upgrade\Domain\Exception\MigrationSetBusyException $exception) {
                $state['operations'][$operation] = 'retryable';
                $state['reason'] = 'Another update is running. Check its status before retrying.';
                $deployment->save($state);
                throw $exception;
            } catch (Throwable $exception) {
                if ($state['operations'][$operation] !== 'retryable') {
                    $state['operations'][$operation] = 'failed';
                }
                $deployment->save($state);
                throw $exception;
            }
        } elseif ($step === 'extensions' && $action === 'next') {
            $state['extensionAttempt'] = 'running';
            $deployment->save($state);
            $result = $forms->installExtensions($_POST);
            $state['extensions'] = array_replace_recursive($state['extensions'] ?? [], $result);
            $state['extensionAttempt'] = 'completed';
            foreach ($result as $group) {
                if (in_array(false, array_column($group, 'install'), true)) {
                    $errors['_'] = 'Some extensions failed. Review their status before continuing.';
                }
            }
            $deployment->save($state);
            if ($errors !== []) {
                $extensions = $forms->extensions();
            } else {
                Deployment::move($state, 1);
            }
        } elseif ($step === 'finish' && $action === 'finish' && empty($state['finalization'])) {
            $state['version'] = (new Step6($dependencyInjector))->getVersion();
            if ($state['version'] === '') {
                throw new RuntimeException('Missing installed version.');
            }
            $state['finalization'] = 'running';
            $deployment->save($state);
            $result = $forms->process('process_step9', ['use_vault' => $state['vault'], 'send_statistics' => ($_POST['statistics'] ?? '') === '1' ? 1 : 0]);
            if (! $result['result']) {
                $state['finalization'] = 'failed';
                $deployment->save($state);
                throw new RuntimeException('Finalization failed.');
            }
            foreach (['database', 'admin', 'vault', 'vault-pending'] as $name) {
                $deployment->write($name, null);
            }
            $dependencyInjector['filesystem']->remove(_CENTREON_VARLIB_ . '/installs/.web-installing');
            $state['finalization'] = 'completed';
            Deployment::move($state, 1);
        } else {
            throw new InvalidArgumentException('This action is unavailable on the current step.');
        }
        if ($errors === []) {
            if ($state['step'] === 'done') {
                $state['completedAt'] = gmdate('Y-m-d H:i:s') . ' UTC';
            }
            $deployment->save($state);
            if (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json') {
                header('Content-Type: application/json');
                echo json_encode(['step' => $state['step'], 'revision' => $state['revision'], 'operations' => $state['operations']]);
                exit;
            }
            $redirect();
        }
    }
    if ($step === 'finish') {
        $state['version'] = (new Step6($dependencyInjector))->getVersion();
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    $errors['_'] = 'Check the request and reload the current step.';
} catch (Throwable $exception) {
    http_response_code(500);
    // SQL, credentials and Vault responses can be present in exception messages.
    error_log(sprintf('Centreon deployment %s at %s: %s (%s:%d)', $state['id'] ?? 'unavailable',
        $step, $exception::class, basename($exception->getFile()), $exception->getLine()));
    $errors['_'] = 'Centreon could not complete this step. Consult the server log before continuing.';
}
require $view;
