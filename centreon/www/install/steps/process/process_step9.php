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

if (! defined('CENTREON_DEPLOYMENT_DIR')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../../../bootstrap.php';
require_once __DIR__ . '/../../../include/common/vault-functions.php';

use App\Kernel;
use Core\Common\Application\Repository\WriteVaultRepositoryInterface;
use Core\Common\Infrastructure\FeatureFlags;
use Core\Installation\Infrastructure\InstallationHelper;
use Symfony\Component\Dotenv\Dotenv;

$step = new CentreonLegacy\Core\Install\Step\Step9($dependencyInjector);
$version = $step->getVersion();

$db = $dependencyInjector['configuration_db'];
$message = '';
try {
    $recorded = $db->query("SELECT value FROM informations WHERE `key` = 'version'")->fetchColumn();
    if ($recorded !== $version || ! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._+-]{0,79}$/D', $version)) {
        throw new RuntimeException('Cannot confirm the installed version.');
    }
    $db->beginTransaction();
    try {
        $db->exec("DELETE FROM options WHERE `key` = 'send_statistics'");
        $db->prepare("INSERT INTO options (`key`, value) VALUES ('send_statistics', ?)")
            ->execute([(int) ($input['send_statistics'] ?? 0)]);
        $db->commit();
    } catch (Throwable $exception) {
        $db->rollBack();
        throw $exception;
    }

    // Handle the migration of the database credentials to Vault.
    (new Dotenv())->bootEnv('/usr/share/centreon/.env');
    $isCloudPlatform = false;
    if (array_key_exists('IS_CLOUD_PLATFORM', $_ENV) && $_ENV['IS_CLOUD_PLATFORM']) {
        $isCloudPlatform = true;
    }
    $featuresFileContent = file_get_contents(__DIR__ . '/../../../../config/features.json');
    $featureFlagManager = new FeatureFlags($isCloudPlatform, $featuresFileContent);
    $isVaultFeatureEnable = $featureFlagManager->isEnabled('vault');
    if ($isVaultFeatureEnable && ($input['use_vault'] ?? false)) {
        $vaultFile = _CENTREON_VARLIB_ . '/vault/vault.json';
        $dependencyInjector['filesystem']->copy(CENTREON_DEPLOYMENT_DIR . '/vault-pending.json', $vaultFile, true);
        $dependencyInjector['filesystem']->chmod($vaultFile, 0640);
    }
    $kernel = Kernel::createForWeb();
    if ($isVaultFeatureEnable && ($input['use_vault'] ?? false) && file_exists(_CENTREON_VARLIB_ . '/vault/vault.json')) {
        $writeVaultRepository = $kernel->getContainer()->get(WriteVaultRepositoryInterface::class);
        $writeVaultRepository->setCustomPath('database');
        $databaseVaultPaths = migrateDatabaseCredentialsToVault($writeVaultRepository);
        if ($databaseVaultPaths !== []) {
            updateConfigFilesWithVaultPath($databaseVaultPaths);
        }
        if ($featureFlagManager->isEnabled('vault_gorgone')) {
            $gorgoneVaultPaths = migrateGorgoneCredentialsToVault($writeVaultRepository);
            if ($gorgoneVaultPaths !== []) {
                updateGorgoneApiFile($gorgoneVaultPaths);
            }
        }
    }

    /** @var InstallationHelper $installationHelper */
    $installationHelper = $kernel->getContainer()->get(InstallationHelper::class);
    if (! $installationHelper->engineContextHasContent()) {
        $installationHelper->writeEngineContextFile();
    }
    $backupDir = _CENTREON_VARLIB_ . '/installs/'
        . '/install-' . $version . '-' . date('Ymd_His');
    $installDir = realpath(__DIR__ . '/../..');
    foreach (['admin', 'database', 'vault'] as $name) {
        $dependencyInjector['filesystem']->remove($installDir . '/tmp/' . $name . '.json');
    }
    $dependencyInjector['filesystem']->mirror($installDir, $backupDir);
    $dependencyInjector['filesystem']->remove($installDir);
    if ($dependencyInjector['filesystem']->exists($installDir)) {
        throw new Exception(
            'Cannot move directory from ' . $installDir . ' to ' . $backupDir
            . ', please move it manually.'
        );
    }

    $result = true;
} catch (Throwable $e) {
    $result = false;
    error_log(sprintf('Centreon finalization: %s (%s:%d)', $e::class, basename($e->getFile()), $e->getLine()));
    $message = 'Check Engine context permissions, Vault configuration and the installation archive directory.';
}

return ['result' => $result, 'message' => $message];
