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
use App\Upgrade\Domain\Exception\MigrationSetBusyException;
use App\Upgrade\Domain\Repository\UpdateRepository;

#[AsCommandHandler]
final readonly class FinishPlatformUpdateCommandHandler
{
    public function __construct(
        private UpdateRepository $updateRepository,
        private UpdateLockerInterface $updateLocker,
        private PlatformUpdateSteps $steps,
    ) {
    }

    /**
     * @throws MigrationSetBusyException when another update holds the lock
     * @throws \RuntimeException when the current version cannot be read
     * @throws \Throwable the failure of a step, once logged
     */
    public function __invoke(FinishPlatformUpdateCommand $command): void
    {
        if (! $this->updateLocker->lock()) {
            throw MigrationSetBusyException::updateInProgress();
        }

        try {
            $currentVersion = $this->updateRepository->findCurrentVersion();
            if ($currentVersion === null || trim($currentVersion) === '') {
                throw new \RuntimeException('Cannot retrieve the current platform version');
            }

            $this->steps->removeInstallDirectory($currentVersion);
        } finally {
            $this->updateLocker->unlock();
        }
    }
}
