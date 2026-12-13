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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media;

use App\MonitoringConfiguration\Application\Command\CreateMediaFolderCommand;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ReservedMediaFolderNameException;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\Shared\Application\Command\CommandBus;
use Webmozart\Assert\Assert;

/**
 * The folder an upload names, created when missing, in its own transaction so that the other uploads of the batch
 * find it. Files uploaded in parallel to the same new folder race to create it: the losers wait for the winner's
 * folder to show, a few times, a tenth of a second apart. When an upload fails after its new folder was created,
 * the folder stays, empty.
 */
final readonly class UploadFolderResolver
{
    public function __construct(
        private CommandBus $commandBus,
        private MediaFolderRepository $folderRepository,
        private int $attempts = 5,
        private int $delayMicroseconds = 100_000,
    ) {
    }

    /**
     * @throws ReservedMediaFolderNameException when the name differs by case only from a system folder's
     * @throws MediaDirectoryOnDiskException when a directory of that name is on disk without a folder
     * @throws MediaFolderAlreadyExistsException when a folder of that name exists but cannot be shown
     */
    public function resolve(MediaDirectory $name): MediaDirectoryId
    {
        $folder = $this->folderRepository->findOneByName($name);
        if (! $folder instanceof MediaFolder) {
            try {
                $folder = $this->commandBus->execute(new CreateMediaFolderCommand($name, null));
                Assert::isInstanceOf($folder, MediaFolder::class);

                return $folder->id();
            } catch (MediaFolderAlreadyExistsException|MediaDirectoryOnDiskException $exception) {
                // a concurrent upload created it, or something that is no folder of ours is in the way
                $folder = $this->awaitFolder($name);
                if (! $folder instanceof MediaFolder) {
                    throw $exception instanceof MediaDirectoryOnDiskException ? new MediaDirectoryOnDiskException($name, 'folderName') : $exception;
                }
            }
        }

        if ($folder->isSystem()) {
            throw new ReservedMediaFolderNameException($folder->name, 'folderName');
        }

        return $folder->id();
    }

    /**
     * The folder a concurrent upload is creating, once its transaction commits; null when none shows in time.
     */
    private function awaitFolder(MediaDirectory $name): ?MediaFolder
    {
        for ($attempt = 1; $attempt <= $this->attempts; $attempt++) {
            $folder = $this->folderRepository->findOneByName($name);
            if ($folder instanceof MediaFolder) {
                return $folder;
            }

            usleep($this->delayMicroseconds);
        }

        return null;
    }
}
