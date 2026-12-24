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

namespace App\Upgrade\Application\Service;

use App\Upgrade\Application\UpgradeLoggerInterface;
use App\Upgrade\Domain\Repository\UpdateRepository;

/**
 * The legacy steps of a platform update, each logged: shared by the whole update and by the upgrade wizard.
 */
final readonly class PlatformUpdateSteps
{
    public function __construct(
        private UpdateRepository $updateRepository,
        private UpgradeLoggerInterface $logger,
    ) {
    }

    /**
     * Runs the legacy scripts of a version.
     *
     * @throws \Throwable the failure of a step, once logged
     */
    public function updateTo(string $version): void
    {
        $this->run($version, 'monitoring_sql', fn () => $this->updateRepository->runMonitoringSql($version));
        $this->run($version, 'php_script', fn () => $this->updateRepository->runScript($version));
        $this->run($version, 'configuration_sql', fn () => $this->updateRepository->runConfigurationSql($version));
        $this->run($version, 'php_post_script', fn () => $this->updateRepository->runPostScript($version));
        $this->run($version, 'update_version_information', fn () => $this->updateRepository->updateVersionInformation($version));
    }

    /**
     * Backs up then removes the install directory, when it is still there.
     *
     * @throws \Throwable the failure of a step, once logged
     */
    public function removeInstallDirectory(string $currentVersion): void
    {
        if (! $this->updateRepository->installDirectoryExists()) {
            return;
        }

        $this->run($currentVersion, 'backup_install_directory', fn () => $this->updateRepository->backupInstallDirectory($currentVersion));
        $this->run($currentVersion, 'remove_install_directory', fn () => $this->updateRepository->removeInstallDirectory());
    }

    /**
     * @throws \Throwable the failure of the step, once logged
     */
    public function run(string $version, string $step, callable $action): void
    {
        $this->logger->step($version, $step, "Starting step '{$step}'");
        $startedAt = microtime(true);
        try {
            $action();
        } catch (\Throwable $exception) {
            $this->logger->stepFailure($version, $step, $exception->getMessage(), $exception);

            throw $exception;
        }
        $durationMs = (int) ((microtime(true) - $startedAt) * 1000);
        $this->logger->stepCompleted($version, $step, $durationMs, "Step '{$step}' completed in {$durationMs}ms");
    }
}
