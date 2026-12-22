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

require_once __DIR__ . '/../../vendor/autoload.php';

use Core\Security\ProviderConfiguration\Domain\Local\Model\SecurityPolicy;

/**
 * Generate random password
 * 12 characters length with at least 1 uppercase, 1 lowercase, 1 number and 1 special character
 *
 * @return string
 */
function generatePassword(): string
{
    $ruleSets = [
        implode('', range('a', 'z')),
        implode('', range('A', 'Z')),
        implode('', range(0, 9)),
        SecurityPolicy::SPECIAL_CHARACTERS_LIST,
    ];
    $allRuleSets = implode('', $ruleSets);
    $passwordLength = 12;

    $password = '';
    foreach ($ruleSets as $ruleSet) {
        $password .= $ruleSet[random_int(0, strlen($ruleSet) - 1)];
    }

    for ($i = 0; $i < ($passwordLength - count($ruleSets)); $i++) {
        $password .= $allRuleSets[random_int(0, strlen($allRuleSets) - 1)];
    }

    return str_shuffle($password);
}

/** Mirrors the default password security policy; null bytes are refused as password_hash() rejects them. */
function isAdminPasswordCompliant(string $password): bool
{
    return mb_strlen($password) >= 12
        && ! str_contains($password, "\0")
        && preg_match('/[a-z]/', $password) === 1
        && preg_match('/[A-Z]/', $password) === 1
        && preg_match('/[0-9]/', $password) === 1
        && preg_match('/[' . preg_quote(SecurityPolicy::SPECIAL_CHARACTERS_LIST, '/') . ']/', $password) === 1;
}

/**
 * The PHP modules that Centreon needs, and the timezone when it is not set.
 *
 * @return array{loaded: array<string, string>, unloaded: array<string, string>}
 */
function getPhpDependencies(): array
{
    $dependencies = ['loaded' => [], 'unloaded' => []];

    foreach (file(__DIR__ . '/var/phplib', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        [$name, $extension] = explode(':', $line);
        $dependencies[extension_loaded($extension) ? 'loaded' : 'unloaded'][$name] = $extension . '.so';
    }

    if (! ini_get('date.timezone')) {
        $dependencies['unloaded']['Timezone'] = _('Set the default timezone in php.ini file');
    }

    return $dependencies;
}

/**
 * The versions with a legacy upgrade script after the given one, oldest first.
 *
 * @return list<string>
 */
function getPendingUpgradeVersions(string $currentVersion): array
{
    $versions = [];
    foreach (glob(__DIR__ . '/php/Update-*.php') ?: [] as $script) {
        if (
            preg_match('/^Update-([a-zA-Z0-9\-.]+)\.php$/D', basename($script), $matches) === 1
            && version_compare($currentVersion, $matches[1], '<')
        ) {
            $versions[] = $matches[1];
        }
    }
    usort($versions, version_compare(...));

    return $versions;
}

/**
 * Whether an upgrade changes the major version: 25.10.4 to 26.10.0 does, 26.10.0 to 26.10.4 does not.
 */
function isMajorUpgrade(string $fromVersion, string $toVersion): bool
{
    $getMajorVersion = static fn (string $version): ?string => preg_match('/^\d+\.\d+/', $version, $matches) === 1
        ? $matches[0]
        : null;
    $from = $getMajorVersion($fromVersion);
    $to = $getMajorVersion($toVersion);

    // An unknown version is never presented as a major upgrade.
    return $from !== null && $to !== null && $from !== $to;
}
