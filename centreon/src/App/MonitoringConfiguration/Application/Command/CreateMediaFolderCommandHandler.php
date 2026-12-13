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
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ReservedMediaFolderNameException;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;
use App\Shared\Application\Command\AsCommandHandler;

/**
 * The directory is created last, so that a failure to create it rolls the database back. A failure of the commit
 * itself, after this handler returns, is not covered: the directory stays without its folder, and a synchronization
 * registers it.
 */
#[AsCommandHandler]
final readonly class CreateMediaFolderCommandHandler
{
    public function __construct(
        private MediaFolderRepository $folderRepository,
        private MediaFileStorageInterface $storage,
    ) {
    }

    /**
     * @throws ReservedMediaFolderNameException
     * @throws MediaFolderAlreadyExistsException
     * @throws MediaDirectoryOnDiskException
     */
    public function __invoke(CreateMediaFolderCommand $command): MediaFolder
    {
        if ($command->name->isSystem()) {
            throw new ReservedMediaFolderNameException($command->name);
        }

        if ($this->folderRepository->findOneByName($command->name) instanceof MediaFolder) {
            throw new MediaFolderAlreadyExistsException($command->name);
        }

        $folder = new MediaFolder(null, $command->name, $command->comment);
        $this->folderRepository->add($folder);
        $this->storage->createDirectory($command->name);

        return $folder;
    }
}
