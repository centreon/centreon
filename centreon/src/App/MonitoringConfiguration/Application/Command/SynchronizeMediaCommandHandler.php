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
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSkippedFile;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSkipReasonEnum;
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
use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

/**
 * An unreadable or empty media root stops the run before anything is removed. A file is registered only when an
 * upload would accept it, an SVG of a user folder sanitized in place first; any other is left on disk and reported
 * with its reason. Adds folders and images in one command (php ADR-0014): an image needs its folder first.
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
        foreach ($this->mediaRepository->findAll(MediaCriteria::unscoped()->forImageManagement()) as $media) {
            $registered[$media->directory->value][$media->name->value] = true;
            $directoryStates[$media->directory->value] ??= $this->storage->inspectDirectory($media->directory);
            if ($this->isGone($media, $directoryStates[$media->directory->value])) {
                $this->mediaRepository->delete($media->id(), $media->directoryId);
                $imagesRemoved++;
            }
        }
        $foldersAdded = 0;
        $imagesAdded = 0;
        $skipped = new Collection([], MediaSkippedFile::class);
        foreach ($found as $directoryName => $filenames) {
            // a directory named with digits only comes back as an integer key
            $directoryName = (string) $directoryName;
            if (preg_match(MediaDirectory::PATTERN, $directoryName) !== 1 || mb_strlen($directoryName) > MediaDirectory::MAX_LENGTH) {
                foreach ($filenames as $filename) {
                    $skipped->add(new MediaSkippedFile($directoryName, $filename, MediaSkipReasonEnum::UnsupportedFolderName));
                }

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

                $skippedFile = $this->register($folders[$directoryName], $filename);
                if ($skippedFile instanceof MediaSkippedFile) {
                    $skipped->add($skippedFile);
                } else {
                    $imagesAdded++;
                }
            }
        }

        $this->mediaRepository->deleteDanglingFolderLinks();

        return new MediaSynchronizationSummary($foldersAdded, $imagesAdded, $imagesRemoved, $skipped);
    }

    /**
     * Gone when its directory is missing, or readable without its file. An unreadable or linked directory, or a
     * name legacy stored with a path, tells nothing.
     */
    private function isGone(Media $media, MediaDirectoryStateEnum $directoryState): bool
    {
        return match ($directoryState) {
            MediaDirectoryStateEnum::Missing => true,
            MediaDirectoryStateEnum::Unreadable, MediaDirectoryStateEnum::Link, MediaDirectoryStateEnum::BrokenLink => false,
            MediaDirectoryStateEnum::Readable => $media->name->isPlainFileName() && ! $this->storage->exists($media->directory, $media->name),
        };
    }

    /**
     * @return MediaSkippedFile|null why the file is left out, null once registered
     */
    private function register(MediaFolder $folder, string $filename): ?MediaSkippedFile
    {
        $skip = static fn (MediaSkipReasonEnum $reason, ?\Throwable $failure = null): MediaSkippedFile => new MediaSkippedFile($folder->directory->value, $filename, $reason, $failure?->getMessage());
        if (! MediaName::isSafe($filename)) {
            return $skip(MediaSkipReasonEnum::UnsupportedFileName);
        }

        $name = new MediaName($filename);
        $extension = $name->extension();
        Assert::notNull($extension);

        $fileInfo = $this->storage->findFileInfo($folder->directory, $name);
        if (! $fileInfo instanceof MediaFileInfo) {
            return $skip(MediaSkipReasonEnum::Unreadable);
        }

        if ($fileInfo->size > Media::MAX_FILE_SIZE) {
            return $skip(MediaSkipReasonEnum::TooLarge);
        }

        try {
            $content = $this->storage->read($folder->directory, $name);
        } catch (MediaStorageFailedException $exception) {
            return $skip(MediaSkipReasonEnum::Unreadable, $exception);
        }

        try {
            $validContent = $this->validator->validateContent($content, $extension);
        } catch (InvalidMediaFileException $exception) {
            return $skip(MediaSkipReasonEnum::InvalidContent, $exception);
        }

        // a system folder's files belong to the packages, served as they are: registered, never rewritten
        if ($validContent !== $content && ! $folder->isSystem()) {
            try {
                $this->storage->write($folder->directory, $name, $validContent);
            } catch (MediaStorageFailedException $exception) {
                return $skip(MediaSkipReasonEnum::Unwritable, $exception);
            }
        }

        $this->mediaRepository->add(new Media(null, $name, $folder->directory, $folder->id(), null, $folder->name));

        return null;
    }
}
