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

namespace App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
use App\Security\Domain\Aggregate\ActingUser;

/**
 * Locks the folders an image write touches, then reads the image: the writes on images and folders all lock
 * folders first, in ascending id order, so that two of them never wait for each other, and none reads what
 * another is about to change.
 */
final readonly class MediaFolderLocks
{
    /** An image moved by another write between the look-up of its folder and the lock is looked up again. */
    private const ATTEMPTS = 3;

    public function __construct(
        private MediaRepository $mediaRepository,
        private MediaFolderRepository $folderRepository,
    ) {
    }

    /**
     * The image, read once its folder and the other given folders are locked; null when it does not exist or is
     * out of the actor's folders.
     *
     * @param list<MediaDirectoryId> $otherFolders such as the folder the image moves to
     */
    public function lockAndFindMedia(MediaId $id, ActingUser $actor, array $otherFolders = []): ?Media
    {
        $locked = [];
        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            $folderId = $this->mediaRepository->findFolderIdOf($id);
            if (! $folderId instanceof MediaDirectoryId) {
                return null;
            }

            $this->lock([$folderId, ...$otherFolders], $locked);
            $media = $this->mediaRepository->findOneInUserFolders($id, $actor);
            if (! $media instanceof Media || $media->isIn($folderId)) {
                return $media;
            }
        }

        throw new \RuntimeException(sprintf('The image %d kept moving to other folders: nothing was changed.', $id->value));
    }

    /**
     * @param list<MediaDirectoryId> $folderIds
     * @param array<int, true> $locked the folders already locked, by id, which this call adds to
     */
    private function lock(array $folderIds, array &$locked): void
    {
        $ids = array_unique(array_map(static fn (MediaDirectoryId $id): int => $id->value, $folderIds));
        sort($ids);
        foreach ($ids as $id) {
            if (! isset($locked[$id])) {
                $this->folderRepository->lock(new MediaDirectoryId($id));
                $locked[$id] = true;
            }
        }
    }
}
