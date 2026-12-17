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
use App\MonitoringConfiguration\Domain\Exception\MediaMovedMeanwhileException;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
use App\Security\Domain\Aggregate\ActingUser;

/**
 * Locks the folders an image write touches, in ascending id order as every image and folder write does, then reads
 * the image. Its folders, every one legacy linked it to, are found before the locks: an image moved meanwhile is
 * refused, rather than locking its new folder out of order.
 */
final readonly class MediaFolderLocks
{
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
     *
     * @throws MediaMovedMeanwhileException when another write moved the image before the locks were taken
     */
    public function lockAndFindMedia(MediaId $id, ActingUser $actor, array $otherFolders = []): ?Media
    {
        $folderIds = array_map(static fn (MediaDirectoryId $folder): int => $folder->value, $this->mediaRepository->findFolderIdsOf($id)->toArray());
        if ($folderIds === []) {
            return null;
        }

        $ids = array_unique([...$folderIds, ...array_map(static fn (MediaDirectoryId $folder): int => $folder->value, $otherFolders)]);
        sort($ids);
        foreach ($ids as $lockedId) {
            $this->folderRepository->lock(new MediaDirectoryId($lockedId));
        }

        $media = $this->mediaRepository->findOneInUserFoldersForUpdate($id, $actor);
        if ($media instanceof Media && ! in_array($media->directoryId->value, $folderIds, true)) {
            throw new MediaMovedMeanwhileException($id);
        }

        return $media;
    }
}
