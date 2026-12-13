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
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaFolder;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSynchronizationSummary;
use App\MonitoringConfiguration\Domain\Exception\InvalidMediaFileException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaCriteria;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaFolderCriteria;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;
use App\MonitoringConfiguration\Domain\Service\MediaFileValidatorInterface;
use App\Shared\Application\Command\AsCommandHandler;
use Webmozart\Assert\Assert;

/**
 * A file found on disk is registered only when an upload would have accepted it: a safe name and a valid image
 * content. Any other file is left on disk, unregistered, and counted as skipped.
 */
#[AsCommandHandler]
final readonly class SynchronizeMediaCommandHandler
{
    public function __construct(
        private MediaRepository $mediaRepository,
        private MediaFolderRepository $folderRepository,
        private MediaFileStorageInterface $storage,
        private MediaFileValidatorInterface $validator,
    ) {
    }

    public function __invoke(SynchronizeMediaCommand $command): MediaSynchronizationSummary
    {
        /** @var array<string, MediaFolder> $folders */
        $folders = [];
        foreach ($this->folderRepository->findAll(MediaFolderCriteria::unscoped()) as $folder) {
            $folders[$folder->name->value] = $folder;
        }

        /** @var array<string, array<string, Media>> $registered */
        $registered = [];
        foreach ($this->mediaRepository->findAll(MediaCriteria::unscoped()) as $media) {
            $registered[$media->directory->value][$media->name->value] = $media;
        }

        $found = $this->storage->scan();
        $foldersAdded = 0;
        $imagesAdded = 0;
        $filesSkipped = 0;
        foreach ($found as $directoryName => $filenames) {
            // a directory named with digits only comes back as an integer key
            $directoryName = (string) $directoryName;
            if (preg_match('/^[a-zA-Z0-9_-]+$/', $directoryName) !== 1 || mb_strlen($directoryName) > MediaDirectory::MAX_LENGTH) {
                $filesSkipped += count($filenames);

                continue;
            }

            $directory = new MediaDirectory($directoryName);
            if (! isset($folders[$directoryName])) {
                $folders[$directoryName] = new MediaFolder(null, $directory);
                $this->folderRepository->add($folders[$directoryName]);
                $foldersAdded++;
            }

            foreach ($filenames as $filename) {
                if (isset($registered[$directoryName][$filename])) {
                    continue;
                }

                if (! $this->register($folders[$directoryName], $filename)) {
                    $filesSkipped++;

                    continue;
                }

                $imagesAdded++;
            }
        }

        $imagesRemoved = 0;
        foreach ($registered as $directoryName => $mediaByName) {
            foreach ($mediaByName as $filename => $media) {
                if (! in_array((string) $filename, $found[$directoryName] ?? [], true)) {
                    $this->mediaRepository->delete($media->id());
                    $imagesRemoved++;
                }
            }
        }

        $this->mediaRepository->deleteDanglingFolderLinks();

        return new MediaSynchronizationSummary($foldersAdded, $imagesAdded, $imagesRemoved, $filesSkipped);
    }

    private function register(MediaFolder $folder, string $filename): bool
    {
        if (! MediaName::isSafe($filename)) {
            return false;
        }

        $name = new MediaName($filename);
        $extension = $name->extension();
        Assert::notNull($extension);

        $content = $this->storage->read($folder->name, $name);
        try {
            $validContent = $this->validator->validateContent($content, $extension);
        } catch (InvalidMediaFileException) {
            return false;
        }

        $this->mediaRepository->add(new Media(null, $name, $folder->name, $folder->id()));
        if ($validContent !== $content) {
            $this->storage->write($folder->name, $name, $validContent);
        }

        return true;
    }
}
