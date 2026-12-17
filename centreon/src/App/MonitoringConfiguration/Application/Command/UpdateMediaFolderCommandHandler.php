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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryStateEnum;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\MissingMediaDirectoryException;
use App\MonitoringConfiguration\Domain\Exception\ReservedMediaFolderNameException;
use App\MonitoringConfiguration\Domain\Exception\SharedMediaDirectoryException;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\NoValue;

/**
 * The directory is renamed last; should the commit then fail, a synchronization forgets the folder's images and
 * registers the renamed directory as a new folder.
 */
#[AsCommandHandler]
final readonly class UpdateMediaFolderCommandHandler
{
    public function __construct(
        private MediaFolderRepository $folderRepository,
        private MediaFileStorageInterface $storage,
    ) {
    }

    /**
     * @throws MediaFolderNotFoundException
     * @throws ReservedMediaFolderNameException
     * @throws MediaFolderAlreadyExistsException
     * @throws SharedMediaDirectoryException
     * @throws MissingMediaDirectoryException
     * @throws MediaDirectoryOnDiskException
     */
    public function __invoke(UpdateMediaFolderCommand $command): void
    {
        // an upload, a move or a deletion in the folder waits for its rename, and the other way round; a rename also
        // waits for any creation or rename, so that the name check below sees a name another one just took
        $command->name instanceof MediaDirectory ? $this->folderRepository->lockAll() : $this->folderRepository->lock($command->id);
        $folder = $this->folderRepository->findOneInUserFoldersForUpdate($command->id, $command->actor);
        if (! $folder instanceof MediaFolder) {
            throw new MediaFolderNotFoundException($command->id);
        }

        $formerName = $folder->name;
        $formerDirectory = $folder->directory;
        if ($command->name instanceof MediaDirectory && ! $command->name->equals($formerName)) {
            if ($command->name->isSystem()) {
                throw new ReservedMediaFolderNameException($command->name);
            }

            $holder = $this->folderRepository->findOneByName($command->name);
            $takenByAnother = $holder instanceof MediaFolder
                ? $holder->id()->value !== $folder->id()->value
                : $this->folderRepository->existsByName($command->name);
            if ($takenByAnother) {
                throw new MediaFolderAlreadyExistsException($command->name);
            }

            if (! $command->name->equals($formerDirectory)) {
                // renaming moves the directory, which another folder may keep its files in
                if ($this->folderRepository->existsAnotherInDirectory($folder)) {
                    throw new SharedMediaDirectoryException($command->id);
                }

                $state = $this->storage->inspectDirectory($formerDirectory);
                if ($state !== MediaDirectoryStateEnum::Readable) {
                    throw new MissingMediaDirectoryException($command->id, $state);
                }
            }

            $folder->rename($command->name);
        }

        if (! $command->comment instanceof NoValue) {
            $folder->changeComment($command->comment);
        }

        $this->folderRepository->update($folder);

        if (! $folder->directory->equals($formerDirectory)) {
            $this->storage->renameDirectory($formerDirectory, $folder->directory);
        }
    }
}
