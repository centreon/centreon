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
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryStateEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaFileInfo;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSynchronizationSummary;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\InvalidMediaFileException;
use App\MonitoringConfiguration\Domain\Exception\MediaRootUnavailableException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaCriteria;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaFolderCriteria;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;
use App\MonitoringConfiguration\Domain\Service\MediaFileValidatorInterface;
use App\Shared\Application\Command\AsCommandHandler;
use Webmozart\Assert\Assert;

/**
 * Never empties the catalogue by mistake: a media root that cannot be read, or that holds no folder at all (an
 * unmounted disk), stops the synchronization before anything is removed, and an image is forgotten only when its
 * own file is checked missing, a symbolic link counting as present.
 *
 * A file found on disk is registered only when an upload would have accepted it: a safe name, a size within the
 * limit and a valid image content. Any other file, or one that cannot be read, is left on disk, unregistered, and
 * counted as skipped. An SVG image is sanitized in place before it is registered, except in a system folder: its
 * files belong to the packages of Centreon and its modules, which would see them altered, and the web server serves
 * them as they are whether they are registered or not; they are registered without being rewritten. The sanitizer
 * also reformats a clean image, so "already clean" cannot be told from its output.
 *
 * Adding a folder and its images in one command changes two aggregates (ADR-0014): an image cannot be registered
 * before its folder exists, and the summary must tell what one run did.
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

    /**
     * @throws MediaRootUnavailableException
     */
    public function __invoke(SynchronizeMediaCommand $command): MediaSynchronizationSummary
    {
        // a second synchronization waits for this one, rather than registering the same files again
        $this->folderRepository->lockAll();
        $found = $this->storage->scan();
        if ($found === []) {
            throw MediaRootUnavailableException::empty();
        }

        /** @var array<string, MediaFolder> $folders by directory */
        $folders = [];
        foreach ($this->folderRepository->findAll(MediaFolderCriteria::unscoped()) as $folder) {
            $folders[$folder->directory->value] ??= $folder;
        }

        /** @var array<string, array<string, true>> $registered */
        $registered = [];
        /** @var array<string, MediaDirectoryStateEnum> $directoryStates */
        $directoryStates = [];
        $imagesRemoved = 0;
        foreach ($this->mediaRepository->findAll(MediaCriteria::unscoped()) as $media) {
            $registered[$media->directory->value][$media->name->value] = true;
            $directoryStates[$media->directory->value] ??= $this->storage->inspectDirectory($media->directory);
            if ($this->isGone($media, $directoryStates[$media->directory->value])) {
                $this->mediaRepository->delete($media->id());
                $imagesRemoved++;
            }
        }
        $foldersAdded = 0;
        $imagesAdded = 0;
        $filesSkipped = 0;
        foreach ($found as $directoryName => $filenames) {
            // a directory named with digits only comes back as an integer key
            $directoryName = (string) $directoryName;
            if (preg_match(MediaDirectory::PATTERN, $directoryName) !== 1 || mb_strlen($directoryName) > MediaDirectory::MAX_LENGTH) {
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

                if ($this->register($folders[$directoryName], $filename)) {
                    $imagesAdded++;
                } else {
                    $filesSkipped++;
                }
            }
        }

        $this->mediaRepository->deleteDanglingFolderLinks();

        return new MediaSynchronizationSummary($foldersAdded, $imagesAdded, $imagesRemoved, $filesSkipped);
    }

    /**
     * Gone only when its directory is gone, or when its directory can be read and its file is missing. A directory
     * that cannot be read, or a link that may stand for a disk not mounted yet, tells nothing of its files, and a
     * name legacy stored with a path cannot be checked.
     */
    private function isGone(Media $media, MediaDirectoryStateEnum $directoryState): bool
    {
        return match ($directoryState) {
            MediaDirectoryStateEnum::Missing => true,
            MediaDirectoryStateEnum::Unreadable, MediaDirectoryStateEnum::Link => false,
            MediaDirectoryStateEnum::Readable => $media->name->isPlainFileName() && ! $this->storage->exists($media->directory, $media->name),
        };
    }

    private function register(MediaFolder $folder, string $filename): bool
    {
        if (! MediaName::isSafe($filename)) {
            return false;
        }

        $name = new MediaName($filename);
        $extension = $name->extension();
        Assert::notNull($extension);

        $fileInfo = $this->storage->findFileInfo($folder->directory, $name);
        if (! $fileInfo instanceof MediaFileInfo || $fileInfo->size > Media::MAX_FILE_SIZE) {
            return false;
        }

        try {
            $content = $this->storage->read($folder->directory, $name);
            $validContent = $this->validator->validateContent($content, $extension);
            if ($validContent !== $content && ! $folder->isSystem()) {
                $this->storage->write($folder->directory, $name, $validContent);
            }
        } catch (InvalidMediaFileException|MediaStorageFailedException) {
            return false;
        }

        $this->mediaRepository->add(new Media(null, $name, $folder->directory, $folder->id(), null, $folder->name));

        return true;
    }
}
