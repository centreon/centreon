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

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryStateEnum;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\InvalidMediaFileException;
use App\MonitoringConfiguration\Domain\Exception\MediaAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\MissingMediaDirectoryException;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;
use App\MonitoringConfiguration\Domain\Service\MediaFileValidatorInterface;
use App\Shared\Application\Command\AsCommandHandler;
use Webmozart\Assert\Assert;

/**
 * The file is written last; should the commit then fail, a synchronization registers it.
 */
#[AsCommandHandler]
final readonly class UploadMediaCommandHandler
{
    public function __construct(
        private MediaRepository $mediaRepository,
        private MediaFolderRepository $folderRepository,
        private MediaFileStorageInterface $storage,
        private MediaFileValidatorInterface $validator,
    ) {
    }

    /**
     * @throws MediaFolderNotFoundException
     * @throws MediaAlreadyExistsException
     * @throws InvalidMediaFileException
     * @throws MissingMediaDirectoryException
     */
    public function __invoke(UploadMediaCommand $command): Media
    {
        // Two uploads whose names end up alike would both find the name free: the second waits for the first here.
        $this->folderRepository->lock($command->folderId);
        $folder = $this->folderRepository->findOneInUserFoldersForUpdate($command->folderId, $command->actor);
        if (! $folder instanceof MediaFolder) {
            throw new MediaFolderNotFoundException($command->folderId, 'folderId');
        }

        // nothing can be written through a link to nothing, nor a directory created in its place
        $state = $this->storage->inspectDirectory($folder->directory);
        if ($state === MediaDirectoryStateEnum::BrokenLink) {
            throw new MissingMediaDirectoryException($folder->id(), $state);
        }

        $extension = $command->name->extension();
        Assert::notNull($extension, 'The file must be a PNG, JPEG, GIF or SVG image.');
        $content = $this->validator->validateUploadedFile($command->uploadedFilePath, $extension);

        $media = $this->mediaRepository->findOneByName($folder->id(), $command->name);
        if ($media instanceof Media) {
            if (! $command->overwrite) {
                throw new MediaAlreadyExistsException($command->name);
            }

            if ($command->comment !== null) {
                $media->changeComment($command->comment);
                $this->mediaRepository->update($media, $media->directoryId);
            }
        } else {
            // A file nobody registered, left there by hand: it is not replaced unasked either.
            if (! $command->overwrite && $this->storage->exists($folder->directory, $command->name)) {
                throw new MediaAlreadyExistsException($command->name);
            }

            $media = new Media(null, $command->name, $folder->directory, $folder->id(), $command->comment, $folder->name);
            $this->mediaRepository->add($media);
        }

        $this->storage->write($folder->directory, $command->name, $content);

        return $media;
    }
}
