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

use App\MonitoringConfiguration\Application\Service\MediaFolderLocks;
use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryStateEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\MediaMovedMeanwhileException;
use App\MonitoringConfiguration\Domain\Exception\MediaNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\MissingMediaDirectoryException;
use App\MonitoringConfiguration\Domain\Exception\MissingMediaFileException;
use App\MonitoringConfiguration\Domain\Exception\SharedMediaImageException;
use App\MonitoringConfiguration\Domain\Exception\UnmovableMediaException;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\NoValue;

/**
 * The file is moved last; should the commit then fail, a synchronization forgets the image and registers the moved
 * file as a new one.
 */
#[AsCommandHandler]
final readonly class UpdateMediaCommandHandler
{
    public function __construct(
        private MediaRepository $mediaRepository,
        private MediaFolderRepository $folderRepository,
        private MediaFileStorageInterface $storage,
        private MediaFolderLocks $locks,
    ) {
    }

    /**
     * @throws MediaNotFoundException
     * @throws MediaFolderNotFoundException
     * @throws MediaAlreadyExistsException
     * @throws UnmovableMediaException
     * @throws MissingMediaFileException
     * @throws MissingMediaDirectoryException
     * @throws MediaMovedMeanwhileException
     * @throws SharedMediaImageException
     */
    public function __invoke(UpdateMediaCommand $command): void
    {
        $target = $command->folderId instanceof MediaDirectoryId ? [$command->folderId] : [];
        $media = $this->locks->lockAndFindMedia($command->id, $command->actor, $target);
        if (! $media instanceof Media) {
            throw new MediaNotFoundException($command->id->value);
        }

        $fromFolderId = $media->directoryId;
        $fromDirectory = $media->directory;
        $fromName = $media->name;

        if ($command->folderId instanceof MediaDirectoryId && ! $media->isIn($command->folderId)) {
            $folder = $this->folderRepository->findOneInUserFoldersForUpdate($command->folderId, $command->actor);
            if (! $folder instanceof MediaFolder) {
                throw new MediaFolderNotFoundException($command->folderId, 'folderId');
            }

            $media->moveTo($folder);
        }

        if (is_string($command->baseName)) {
            $media->rename($media->name->withBaseName($command->baseName));
        }

        $this->assertNoOtherLinkIsBroken($media, $fromFolderId, $fromName);

        $moved = ! $media->isIn($fromFolderId);
        $relocated = ! $media->directory->equals($fromDirectory) || ! $media->name->equals($fromName);
        if ($relocated) {
            if (! $fromName->isPlainFileName()) {
                throw new UnmovableMediaException($command->id);
            }

            if (! $this->storage->exists($fromDirectory, $fromName)) {
                throw new MissingMediaFileException($command->id);
            }

            if (! $media->directory->equals($fromDirectory)) {
                $state = $this->storage->inspectDirectory($media->directory);
                if ($state === MediaDirectoryStateEnum::BrokenLink) {
                    throw new MissingMediaDirectoryException($media->directoryId, $state);
                }
            }

        }

        // into a folder of the same directory, the file stays: only the database is checked
        if ($relocated || $moved) {
            $this->assertNameIsFree($media, onDisk: $relocated);
        }

        if (! $command->comment instanceof NoValue) {
            $media->changeComment($command->comment);
        }

        $this->mediaRepository->update($media, $fromFolderId);

        if ($relocated) {
            $this->storage->move($fromDirectory, $fromName, $media->directory, $media->name);
        }
    }

    /**
     * Legacy may have linked the image to several folders, each holding a file of its name: only the link it was
     * read through may change.
     */
    private function assertNoOtherLinkIsBroken(Media $media, MediaDirectoryId $fromFolderId, MediaName $fromName): void
    {
        $moved = ! $media->isIn($fromFolderId);
        $renamed = ! $media->name->equals($fromName);
        if (! $moved && ! $renamed) {
            return;
        }

        $linkedFolderIds = array_map(static fn (MediaDirectoryId $id): int => $id->value, $this->mediaRepository->findFolderIdsOf($media->id())->toArray());
        if ($renamed && count($linkedFolderIds) > 1) {
            throw SharedMediaImageException::renamed($media->id());
        }

        if ($moved && in_array($media->directoryId->value, $linkedFolderIds, true)) {
            throw SharedMediaImageException::movedIntoALinkedFolder($media->id());
        }
    }

    private function assertNameIsFree(Media $media, bool $onDisk): void
    {
        $holder = $this->mediaRepository->findOneByName($media->directoryId, $media->name);
        if ($holder instanceof Media && $holder->id()->value !== $media->id()->value) {
            throw new MediaAlreadyExistsException($media->name);
        }

        if ($onDisk && ! $holder instanceof Media && $this->storage->exists($media->directory, $media->name)) {
            throw new MediaAlreadyExistsException($media->name);
        }
    }
}
