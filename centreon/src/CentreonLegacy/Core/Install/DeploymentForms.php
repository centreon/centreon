<?php

declare(strict_types=1);

namespace CentreonLegacy\Core\Install;

use CentreonLegacy\Core\Install\Step\Step3;
use CentreonLegacy\Core\Install\Step\Step4;
use CentreonLegacy\Core\Install\Step\Step5;
use CentreonLegacy\Core\Install\Step\Step6;
use CentreonLegacy\Core\Install\Step\Step6Vault;
use CentreonLegacy\Core\Install\Step\Step8;
use Pimple\Container;

final readonly class DeploymentForms
{
    private const PROCESSES = [
        'engine' => 'process_step3', 'broker' => 'process_step4', 'admin' => 'process_step5',
        'database' => 'process_step6', 'vault' => 'process_step_vault',
    ];

    public function __construct(private Container $services, private string $processDirectory)
    {
    }

    /** Invoke an existing installation operation with the relative paths it expects. */
    public function process(string $script, array $input = []): mixed
    {
        $dependencyInjector = $this->services;
        $cwd = getcwd();
        chdir($this->processDirectory);
        try {
            return require $this->processDirectory . '/' . $script . '.php';
        } finally {
            chdir($cwd);
        }
    }

    public function fields(string $step): array
    {
        if ($step === 'engine' || $step === 'broker') {
            $fields = $step === 'engine' ? (new Step3($this->services))->getEngineParameters()
                : (new Step4($this->services))->getBrokerParameters();
            foreach ($fields as &$field) {
                $field['type'] = 'text';
            }

            return $fields;
        }

        [$labels, $values] = match ($step) {
            'admin' => [[
                'firstname' => 'First name', 'lastname' => 'Last name', 'email' => 'Email',
                'admin_password' => 'Administrator password', 'confirm_password' => 'Confirm password',
            ], (new Step5($this->services))->getAdminConfiguration()],
            'database' => [[
                'address' => 'Database host', 'port' => 'Port', 'root_user' => 'Database administrator',
                'root_password' => 'Database administrator password', 'db_configuration' => 'Configuration database',
                'db_storage' => 'Storage database', 'db_user' => 'Centreon database user',
                'db_password' => 'Centreon database password', 'db_password_confirm' => 'Confirm database password',
            ], (new Step6($this->services))->getDatabaseConfiguration()],
            'vault' => [[
                'address' => 'Vault host', 'port' => 'Port', 'root_path' => 'Centreon storage path',
                'role_id' => 'Role ID', 'secret_id' => 'Secret ID',
            ], (new Step6Vault($this->services))->getVaultConfiguration()],
            default => [[], []],
        };
        $fields = [];
        foreach ($labels as $name => $label) {
            $secret = str_contains($name, 'password') || in_array($name, ['role_id', 'secret_id'], true);
            $value = $values[$name] ?? '';
            if ($step === 'database' && $value === '') {
                $value = ['address' => 'localhost', 'port' => '3306', 'root_user' => 'root'][$name] ?? '';
            }
            $fields[$name] = [
                'label' => $label, 'value' => $secret ? '' : $value,
                'type' => $secret ? 'password' : ($name === 'email' ? 'email' : 'text'),
                'required' => $name !== 'root_password',
            ];
        }

        return $fields;
    }

    public function validate(string $step, array $submitted, bool $vaultAvailable): array
    {
        $fields = $this->fields($step);
        $input = [];
        $errors = [];
        foreach ($fields as $name => $field) {
            $value = $submitted[$name] ?? '';
            if (! is_string($value) || strlen($value) > 4096 || preg_match('/[\x00-\x1f\x7f]/', $value)
                || ! preg_match('//u', $value)) {
                $errors[$name] = 'Enter a single line of text.';
                continue;
            }
            $input[$name] = $value;
            if ($field['required'] && trim($value) === '') {
                $errors[$name] = 'This field is required.';
            }
        }
        if ($errors !== []) {
            return $errors;
        }
        if ($step === 'database' || $step === 'vault') {
            if (! filter_var($input['address'], FILTER_VALIDATE_IP)
                && ! filter_var($input['address'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                $errors['address'] = 'Enter a hostname or IP address.';
            }
            if (! ctype_digit($input['port']) || (int) $input['port'] < 1 || (int) $input['port'] > 65535) {
                $errors['port'] = 'Enter a port between 1 and 65535.';
            }
        }
        if ($step === 'database') {
            foreach (['db_configuration', 'db_storage'] as $name) {
                if (! preg_match('/^[A-Za-z0-9_$-]{1,64}$/D', $input[$name])) {
                    $errors[$name] = 'Enter a valid database name (up to 64 characters).';
                }
            }
            if (strcasecmp($input['db_configuration'], $input['db_storage']) === 0) {
                $errors['db_storage'] = 'Use a separate database for storage.';
            }
            if ($vaultAvailable && ($submitted['use_vault'] ?? '') === '1') {
                $input['use_vault'] = '1';
            }
        }
        if ($errors !== []) {
            return $errors;
        }
        $result = $this->process(self::PROCESSES[$step], $input);
        foreach (['required' => 'This field is required.', 'file_not_found' => 'File not found.',
            'directory_not_found' => 'Directory not found.'] as $key => $message) {
            foreach ($result[$key] ?? [] as $field) {
                $errors[$field] = $message;
            }
        }
        if (($result['password'] ?? true) === false) {
            $errors[$step === 'admin' ? 'confirm_password' : 'db_password_confirm'] = 'Passwords must match.';
        }
        if (($result['password_security_policy'] ?? true) === false) {
            $errors['admin_password'] = 'Use at least 12 characters with uppercase, lowercase, a digit and one of @$!%*?&.';
        }
        if (($result['email'] ?? true) === false) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($step === 'database' && ! empty($result['connection'])) {
            $errors[$result['connection_field'] ?? 'address'] = $result['connection'];
        } elseif (! empty($result['connection_error'])) {
            $errors['address'] = 'Connection check failed. Verify the host, credentials and supported server version.';
        }

        return $errors;
    }

    public function extensions(): array
    {
        $step = new Step8($this->services);
        $widgets = $step->getWidgets();
        $webVersion = $step->getVersion();
        foreach ($widgets as $id => $widget) {
            if ($widget['is_internal']) {
                $versionKey = $widget['is_installed'] ? 'installed_version' : 'available_version';
                $widgets[$id][$versionKey] = $webVersion;
            }
        }

        return ['modules' => $step->getModules(), 'widgets' => $widgets];
    }

    public function installExtensions(array $input): array
    {
        $selection = [];
        foreach ($this->extensions() as $group => $available) {
            $requested = $input[$group] ?? [];
            if (! is_array($requested) || ! array_is_list($requested)) {
                throw new \InvalidArgumentException('Invalid extension selection.');
            }
            foreach ($requested as $id) {
                if (! is_string($id) || ! isset($available[$id])) {
                    throw new \InvalidArgumentException('Unknown extension.');
                }
                if (empty($available[$id]['is_installed'])) {
                    $selection[$group][] = $id;
                }
            }
        }

        return $this->process('process_step8', $selection);
    }
}
