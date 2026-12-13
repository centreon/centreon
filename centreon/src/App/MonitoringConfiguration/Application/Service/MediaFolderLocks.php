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
 * Locks the folders an image write touches, then reads the image. The writes on images and folders all lock
 * folders first, in ascending id order, so that two of them never wait for each other, and none reads what another
 * is about to change. The image's folder is found before the locks: an image another write moved meanwhile is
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
        $folderId = $this->mediaRepository->findFolderIdOf($id);
        if (! $folderId instanceof MediaDirectoryId) {
            return null;
        }

        $ids = array_unique(array_map(static fn (MediaDirectoryId $folder): int => $folder->value, [$folderId, ...$otherFolders]));
        sort($ids);
        foreach ($ids as $lockedId) {
            $this->folderRepository->lock(new MediaDirectoryId($lockedId));
        }

        $media = $this->mediaRepository->findOneInUserFolders($id, $actor);
        if ($media instanceof Media && ! $media->isIn($folderId)) {
            throw new MediaMovedMeanwhileException($id);
        }

        return $media;
    }
}
