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

namespace App\MonitoringConfiguration\Domain\Repository;

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaCriteria;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

interface MediaRepository
{
    public function existsOne(MediaId $id): bool;

    /**
     * Every media linked to a folder, or only those the image management works on, see
     * {@see MediaCriteria::forImageManagement()}.
     *
     * @return \IteratorAggregate<int, Media>&\Countable
     */
    public function findAll(MediaCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * Every requested id's media, for bulk display purposes (e.g. a sibling aggregate that only
     * references a media by id, such as a host's icon), read as {@see findAll()} reads it without
     * {@see MediaCriteria::forImageManagement()}. An id absent from the result no longer exists, or names no file.
     *
     * @param Collection<MediaId> $ids
     *
     * @return Collection<Media> indexed by media id
     */
    public function findByIds(Collection $ids): Collection;

    /**
     * Every folder the media is linked to, whoever asks, in ascending id order: what a write locks before it reads
     * the media. Empty for an unknown media.
     *
     * @return Collection<MediaDirectoryId>
     */
    public function findFolderIdsOf(MediaId $id): Collection;

    /**
     * The media, when it is in a folder the actor may manage: one of their image folders, never a system folder.
     * A plain read, which never waits for a lock.
     */
    public function findOneInUserFolders(MediaId $id, ActingUser $actor): ?Media;

    /**
     * As {@see findOneInUserFolders()}, read as last committed and locked until the transaction ends: for a write,
     * once its folder is locked.
     */
    public function findOneInUserFoldersForUpdate(MediaId $id, ActingUser $actor): ?Media;

    /**
     * The media of that file name in the folder, whoever asks. File names are compared as the file system
     * compares them: with regard to case. Read as last committed, not as the transaction first saw it, so that a
     * check made once the folder is locked sees what a concurrent write just stored.
     */
    public function findOneByName(MediaDirectoryId $folderId, MediaName $name): ?Media;

    /**
     * What references each media: every requested id is in the result, with no reference for an unused or unknown media.
     *
     * @param Collection<MediaId> $ids
     *
     * @return Collection<MediaUsage> indexed by media id
     */
    public function findUsages(Collection $ids): Collection;

    public function add(Media $media): void;

    /**
     * Saves its name and comment, and moves its link to the folder it was read through, which legacy may have
     * linked it to among others, to its current folder.
     */
    public function update(Media $media, MediaDirectoryId $fromFolderId): void;

    /**
     * Removes its link to the folder, and the media once no folder links it.
     */
    public function delete(MediaId $id, MediaDirectoryId $folderId): void;

    /**
     * Removes the folder links whose media or folder no longer exists, which legacy deletions left behind.
     *
     * @return int the links removed
     */
    public function deleteDanglingFolderLinks(): int;
}
