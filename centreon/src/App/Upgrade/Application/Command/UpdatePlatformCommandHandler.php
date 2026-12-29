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

namespace App\Upgrade\Application\Command;

use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use App\Upgrade\Application\CacheClearerInterface;
use App\Upgrade\Application\DbmsVersionValidatorInterface;
use App\Upgrade\Application\EngineContextWriterInterface;
use App\Upgrade\Application\Service\MigrationApplier;
use App\Upgrade\Application\Service\TargetVersionRecorder;
use App\Upgrade\Application\UpdateLockerInterface;
use App\Upgrade\Application\UpgradeLoggerInterface;
use App\Upgrade\Domain\Exception\ClosingStepsFailedException;
use App\Upgrade\Domain\Exception\MigrationSetBusyException;
use App\Upgrade\Domain\Exception\ModuleUpdatesFailedException;
use App\Upgrade\Domain\Model\ModuleUpdateFailure;
use App\Upgrade\Domain\Model\UpgradeTargetVersion;
use App\Upgrade\Domain\Repository\ModuleRepository;
use App\Upgrade\Domain\Repository\UpdateRepository;
use App\Upgrade\Domain\Repository\UpdateScriptFinder;
use App\Upgrade\Domain\Repository\WidgetRepository;

#[AsCommandHandler]
final readonly class UpdatePlatformCommandHandler
{
    public function __construct(
        private UpdateRepository $updateRepository,
        private UpdateScriptFinder $updateScriptFinder,
        private UpdateLockerInterface $updateLocker,
        private DbmsVersionValidatorInterface $dbmsVersionValidator,
        private ModuleRepository $moduleRepository,
        private WidgetRepository $widgetRepository,
        private EngineContextWriterInterface $engineContextWriter,
        private CacheClearerInterface $cacheClearer,
        private UpgradeLoggerInterface $logger,
        private MigrationApplier $migrationApplier,
        private TargetVersionRecorder $targetVersionRecorder,
    ) {
    }

    /**
     * @throws \RuntimeException when the current version cannot be read
     * @throws MigrationSetBusyException when another update holds the lock
     * @throws ClosingStepsFailedException when closing steps failed, after all of them ran
     * @throws \Throwable any failure thrown by validation, the repositories or the migrations (re-thrown after the lock is released and the failure is logged)
     *
     * @return Collection<ModuleUpdateFailure> the modules left outdated, to retry from the Extension Manager: the update itself succeeded
     */
    public function __invoke(UpdatePlatformCommand $command): Collection
    {
        $startedAt = microtime(true);
        $currentVersion = null;
        $targetVersion = null;
        $startEmitted = false;

        try {
            $this->dbmsVersionValidator->validateOrFail();

            if (! $this->updateLocker->lock()) {
                throw MigrationSetBusyException::updateInProgress();
            }

            try {
                $currentVersion = $this->updateRepository->findCurrentVersion();
                if ($currentVersion === null || trim($currentVersion) === '') {
                    throw new \RuntimeException('Cannot retrieve the current platform version');
                }

                $availableUpdates = $this->updateScriptFinder->findOrderedAvailableUpdates($currentVersion);
                $legacyVersion = UpgradeTargetVersion::reachedByLegacyScripts($currentVersion, $availableUpdates);
                $targetVersion = $this->targetVersionRecorder->resolve($legacyVersion);

                $this->logger->start($currentVersion, $targetVersion);
                $startEmitted = true;

                // The handler owns step sequencing and logging; the repository only runs each operation.
                foreach ($availableUpdates as $version) {
                    $this->runStep($version, 'monitoring_sql', fn () => $this->updateRepository->runMonitoringSql($version));
                    $this->runStep($version, 'php_script', fn () => $this->updateRepository->runScript($version));
                    $this->runStep($version, 'configuration_sql', fn () => $this->updateRepository->runConfigurationSql($version));
                    $this->runStep($version, 'php_post_script', fn () => $this->updateRepository->runPostScript($version));
                    $this->runStep($version, 'update_version_information', fn () => $this->updateRepository->updateVersionInformation($version));
                }

                $this->migrationApplier->applyWebSets();

                if ($this->updateRepository->installDirectoryExists()) {
                    $this->runStep($currentVersion, 'backup_install_directory', fn () => $this->updateRepository->backupInstallDirectory($currentVersion));
                    $this->runStep($currentVersion, 'remove_install_directory', fn () => $this->updateRepository->removeInstallDirectory());
                }

                // Every closing step runs: the modules upgraded before a failure still need the cache clear.
                $failures = [];
                foreach ([
                    'modules_update' => fn () => $this->moduleRepository->updateAll(),
                    'widgets_update' => fn () => $this->widgetRepository->updateAll(),
                    'engine_context' => fn () => $this->engineContextWriter->writeIfMissing(),
                    'cache_clear' => fn () => $this->cacheClearer->clear(),
                ] as $step => $action) {
                    try {
                        $this->runStep($currentVersion, $step, $action);
                    } catch (\Throwable $exception) {
                        $failures[$step] = $exception;
                    }
                }
                $moduleFailures = new Collection([], ModuleUpdateFailure::class);
                if (array_keys($failures) === ['modules_update'] && $failures['modules_update'] instanceof ModuleUpdatesFailedException) {
                    // As the wizard does: the platform is up to date, the modules are retried from the Extension Manager.
                    $moduleFailures = $failures['modules_update']->failures;
                } elseif ($failures !== []) {
                    throw new ClosingStepsFailedException($failures);
                }

                $durationMs = (int) ((microtime(true) - $startedAt) * 1000);
                $this->logger->success(
                    $currentVersion,
                    $targetVersion,
                    $durationMs,
                    array_values(array_map(static fn (ModuleUpdateFailure $failure): string => $failure->module, $moduleFailures->toArray())),
                );

                return $moduleFailures;
            } finally {
                $this->updateLocker->unlock();
            }
        } catch (\Throwable $exception) {
            if ($startEmitted) {
                // The lifecycle is open: close it with a balanced upgrade.failure.
                $this->logger->failure($currentVersion, $targetVersion, $exception->getMessage(), $exception);
            } else {
                // The failure happened before start() (validation / lock / version read), so there is no
                // start to balance: emit a standalone upgrade.error instead of a dangling failure, keeping
                // the attempt visible in the upgrade channel.
                $this->logger->error($currentVersion ?? 'unknown', $exception->getMessage(), $exception);
            }

            throw $exception;
        }
    }

    private function runStep(string $version, string $step, callable $action): void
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
