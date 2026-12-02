<?php

declare(strict_types=1);

namespace CentreonLegacy\Core\Install;

use RuntimeException;

/** Private state for the web installer. */
final class Deployment
{
    public const OPERATIONS = [
        'configFileSetup' => 'Configuration files',
        'installConfigurationDb' => 'Configuration database',
        'installStorageDb' => 'Storage database',
        'createDbUser' => 'Database user',
        'insertBaseConf' => 'Initial configuration',
        'partitionTables' => 'Table partitions',
        'generationCache' => 'Application cache',
    ];

    public const UPDATE_STEPS = [
        'monitoring_sql' => 'Realtime database', 'php_script' => 'Pre-migration script',
        'configuration_sql' => 'Configuration database', 'php_post_script' => 'Post-migration script',
        'update_version_information' => 'Record version', 'migrations:realtime' => 'Realtime schema migrations',
        'migrations:configuration' => 'Configuration schema migrations', 'backup_install_directory' => 'Archive installation files',
        'remove_install_directory' => 'Remove installation directory', 'modules_update' => 'Update modules',
        'widgets_update' => 'Update widgets', 'engine_context' => 'Engine context', 'cache_clear' => 'Application cache',
    ];

    private $lock;

    public function __construct(public readonly string $directory, bool $readOnly = false)
    {
        if (! $readOnly && ! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create private setup storage.');
        }
        $permissions = fileperms($directory);
        if (is_link($directory) || $permissions === false || ($permissions & 0077) !== 0) {
            throw new RuntimeException('Setup storage must be a private directory with mode 0700.');
        }
        if ($readOnly) {
            // State changes use atomic rename. Readers can observe long operations without taking the writer lock.
            return;
        }
        $this->lock = fopen($directory . '/lock', 'c');
        if (! $this->lock || ! flock($this->lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock setup storage.');
        }
    }

    public function writerActive(): bool
    {
        $probe = fopen($this->directory . '/lock', 'r');
        if (! $probe) {
            throw new RuntimeException('Cannot read deployment lock.');
        }
        try {
            return ! flock($probe, LOCK_SH | LOCK_NB);
        } finally {
            fclose($probe);
        }
    }

    public function read(string $name, mixed $default = null): mixed
    {
        $path = $this->directory . '/' . $name . '.json';

        return is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : $default;
    }

    public function write(string $name, mixed $value): void
    {
        if (! $this->lock) {
            throw new RuntimeException('Setup state is read-only.');
        }
        $temporary = tempnam($this->directory, '.setup-');
        try {
            $data = json_encode($value, JSON_THROW_ON_ERROR);
            if ($temporary === false || file_put_contents($temporary, $data) !== strlen($data)
                || ! rename($temporary, $this->directory . '/' . $name . '.json')) {
                throw new RuntimeException('Cannot save setup state.');
            }
        } finally {
            if ($temporary && is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /** Called with the writer lock when the package contains installation files. */
    public function start(string $install, string $configFile): array
    {
        $state = $this->read('state');
        if ($state !== null && $state['step'] !== 'done') {
            return $state;
        }
        $installed = is_file($configFile);
        $tmp = $install . '/tmp';
        if (is_file($tmp . '/step.json')) {
            $legacy = json_decode(file_get_contents($tmp . '/step.json'), true, flags: JSON_THROW_ON_ERROR);
            if ($installed || (int) $legacy['step'] >= 7) {
                throw new RuntimeException('An older installation has already started writing configuration or databases.');
            }
        }
        if (! $installed) {
            foreach (['createTables', 'createTablesCentstorage', 'installBroker', 'insertACL'] as $cursor) {
                if (is_file($tmp . '/' . $cursor)) {
                    throw new RuntimeException('An existing database installation cursor needs to be reconciled.');
                }
            }
        }
        if (isset($legacy)) {
            foreach (['database', 'admin', 'vault'] as $name) {
                $path = $tmp . '/' . $name . '.json';
                if (is_file($path)) {
                    $parameters = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
                    unset($parameters['confirm_password'], $parameters['db_password_confirm'], $parameters['secret_id'], $parameters['role_id']);
                    $this->write($name, $parameters);
                    if (! unlink($path)) {
                        throw new RuntimeException('Cannot move legacy credentials to private storage.');
                    }
                }
            }
        }
        $state = [
            'id' => bin2hex(random_bytes(16)), 'mode' => $installed ? 'upgrade' : 'install', 'step' => 'welcome',
            'revision' => 0, 'operations' => [], 'vault' => false, 'editing' => false,
        ];
        $this->write('progress', []);
        $this->write('state', $state);

        return $state;
    }

    /** The caller holds the deployment writer lock, so the recorded web request has already stopped. */
    public function releaseInterruptedUpdate(): void
    {
        $state = $this->read('state');
        $marker = dirname($this->directory) . '/installs/.web-updating';
        if (! $this->lock || ($state['mode'] ?? '') !== 'upgrade' || ! is_file($marker)
            || file_get_contents($marker) !== $state['id']) {
            throw new RuntimeException('There is no matching reserved update.');
        }
        $key = array_search('running', $state['operations'], true);
        if ($key !== false) {
            $state['operations'][$key] = 'failed';
            $this->save($state);
        } elseif (! in_array('failed', $state['operations'], true)) {
            throw new RuntimeException('Only an interrupted or failed operation can release its reservation.');
        }
        if (! unlink($marker)) {
            throw new RuntimeException('Cannot release the update reservation.');
        }
    }

    public function save(array &$state): void
    {
        ++$state['revision'];
        $this->write('state', $state);
    }

    public static function operations(array $state): array
    {
        if (($state['mode'] ?? 'install') === 'install') {
            return self::OPERATIONS;
        }
        $steps = [];
        foreach ($state['versions']['pending'] ?? [] as $version) {
            $steps['version:' . $version] = $version;
        }
        $steps['upgrade'] = 'Platform update';

        return $steps;
    }

    public static function route(array $state): array
    {
        if ($state['mode'] === 'upgrade') {
            return ['welcome', 'checks', 'review', 'execute', 'done'];
        }

        return array_merge(['welcome', 'checks', 'engine', 'broker', 'admin', 'database'],
            $state['vault'] ? ['vault'] : [], ['review', 'execute', 'extensions', 'finish', 'done']);
    }

    public static function move(array &$state, int $direction): void
    {
        $route = self::route($state);
        $index = array_search($state['step'], $route, true);
        if ($index === false || ! isset($route[$index + $direction])) {
            throw new RuntimeException('Invalid step.');
        }
        if ($direction === 1 && $state['editing'] && ! ($state['step'] === 'database' && $state['vault'])) {
            $state['step'] = 'review';
            $state['editing'] = false;
        } else {
            $state['step'] = $route[$index + $direction];
        }
    }
}
