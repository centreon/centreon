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
use App\Upgrade\Application\Service\PlatformUpdateSteps;
use App\Upgrade\Application\UpdateLockerInterface;
use App\Upgrade\Application\UpgradeLoggerInterface;
use App\Upgrade\Domain\Exception\MigrationSetBusyException;
use App\Upgrade\Domain\Repository\UpdateRepository;
use App\Upgrade\Domain\Repository\UpdateScriptFinder;

/**
 * One version per call: the upgrade wizard shows its progress between two.
 */
#[AsCommandHandler]
final readonly class UpdatePlatformToVersionCommandHandler
{
    public function __construct(
        private UpdateRepository $updateRepository,
        private UpdateScriptFinder $updateScriptFinder,
        private UpdateLockerInterface $updateLocker,
        private UpgradeLoggerInterface $logger,
        private PlatformUpdateSteps $steps,
    ) {
    }

    /**
     * @throws MigrationSetBusyException when another update holds the lock
     * @throws \InvalidArgumentException when the version is not the next update
     * @throws \RuntimeException when the current version cannot be read
     * @throws \Throwable the failure of a step, once logged
     *
     * @return string|null the next update, null after the last one
     */
    public function __invoke(UpdatePlatformToVersionCommand $command): ?string
    {
        $startedAt = microtime(true);
        $currentVersion = null;
        $startEmitted = false;
        try {
            if (! $this->updateLocker->lock()) {
                throw MigrationSetBusyException::updateInProgress();
            }

            try {
                $currentVersion = $this->updateRepository->findCurrentVersion();
                if ($currentVersion === null || trim($currentVersion) === '') {
                    throw new \RuntimeException('Cannot retrieve the current platform version');
                }

                $availableUpdates = $this->updateScriptFinder->findOrderedAvailableUpdates($currentVersion);
                // A refresh after a lost response: the version ran, the wizard did not record it.
                if ($command->version === $currentVersion) {
                    $this->logger->info($currentVersion, 'Already applied: skipped');

                    return $availableUpdates[0] ?? null;
                }
                if (($availableUpdates[0] ?? null) !== $command->version) {
                    throw new \InvalidArgumentException(sprintf(
                        '%s is not the next update of %s: %s',
                        $command->version,
                        $currentVersion,
                        isset($availableUpdates[0]) ? $availableUpdates[0] . ' is' : 'none is available',
                    ));
                }

                $this->logger->start($currentVersion, $command->version);
                $startEmitted = true;
                $this->steps->updateTo($command->version);
                $this->logger->success($currentVersion, $command->version, (int) ((microtime(true) - $startedAt) * 1000));

                return $availableUpdates[1] ?? null;
            } finally {
                $this->updateLocker->unlock();
            }
        } catch (\Throwable $exception) {
            if ($startEmitted) {
                $this->logger->failure($currentVersion, $command->version, $exception->getMessage(), $exception);
            } else {
                $this->logger->error($currentVersion ?? 'unknown', $exception->getMessage(), $exception);
            }

            throw $exception;
        }
    }
}
