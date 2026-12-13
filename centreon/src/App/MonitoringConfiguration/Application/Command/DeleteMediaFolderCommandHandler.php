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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\SharedMediaDirectoryException;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;
use App\Shared\Application\Command\AsCommandHandler;

/**
 * The directory is deleted last, so that a failure to delete it rolls the database back. The command bus commits
 * after this handler returns: should the commit itself fail, the folder stays registered without its directory,
 * which the next synchronization reconciles by forgetting its images.
 *
 * Deleting a folder deletes its images, a second aggregate (ADR-0014): they cannot outlive their directory, and
 * deleting them through events would leave rows pointing to removed files between the two transactions.
 */
#[AsCommandHandler]
final readonly class DeleteMediaFolderCommandHandler
{
    public function __construct(
        private MediaFolderRepository $folderRepository,
        private MediaFileStorageInterface $storage,
    ) {
    }

    /**
     * @throws MediaFolderNotFoundException
     * @throws SharedMediaDirectoryException
     */
    public function __invoke(DeleteMediaFolderCommand $command): void
    {
        // an upload or a move into the folder waits for the deletion, rather than landing in a removed directory
        $this->folderRepository->lock($command->id);
        $folder = $this->folderRepository->findOneInUserFolders($command->id, $command->actor);
        if (! $folder instanceof MediaFolder) {
            throw new MediaFolderNotFoundException($command->id);
        }

        if ($this->folderRepository->existsAnotherInDirectory($folder)) {
            throw new SharedMediaDirectoryException($command->id);
        }

        $this->folderRepository->delete($folder->id());
        $this->storage->deleteDirectory($folder->directory);
    }
}
