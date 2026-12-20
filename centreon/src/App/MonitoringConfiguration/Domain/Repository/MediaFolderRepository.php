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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaFolderCriteria;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

interface MediaFolderRepository
{
    /**
     * @return \IteratorAggregate<int, MediaFolder>&\Countable
     */
    public function findAll(MediaFolderCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * The folder, when the actor may manage it: one of their image folders, never a system folder. A plain read,
     * which never waits for a lock.
     */
    public function findOneInUserFolders(MediaDirectoryId $id, ActingUser $actor): ?MediaFolder;

    /**
     * As {@see findOneInUserFolders()}, read as last committed and locked until the transaction ends: for a write.
     */
    public function findOneInUserFoldersForUpdate(MediaDirectoryId $id, ActingUser $actor): ?MediaFolder;

    /**
     * The folder of that name, system folders included, whoever asks. Names are compared as the database
     * compares them: without regard to case.
     */
    public function findOneByName(MediaDirectory $name): ?MediaFolder;

    /**
     * Whether a folder has that name or directory, without regard to case, legacy folders that cannot be shown
     * included, the excepted one left out: a new or renamed folder never takes a name another folder already has.
     * A locking read of the last committed rows: call it once every folder is locked.
     */
    public function existsByName(MediaDirectory $name, ?MediaDirectoryId $except = null): bool;

    /**
     * How many media each folder holds, as the image listing shows them: legacy rows whose stored name cannot name
     * a file are not counted, though deleting the folder removes them too. Every requested id is in the result,
     * with zero for an empty or unknown folder.
     *
     * @param Collection<MediaDirectoryId> $ids
     *
     * @return array<int, int> indexed by folder id
     */
    public function countMedia(Collection $ids): array;

    /**
     * What references the media of each folder, summed per folder: every requested id is in the result, with no
     * reference for an empty or unknown folder.
     *
     * @param Collection<MediaDirectoryId> $ids
     *
     * @return Collection<MediaUsage> indexed by folder id
     */
    public function findUsages(Collection $ids): Collection;

    /**
     * Locks the folder until the current transaction ends, so that concurrent writes of names into it run one
     * after the other. An unknown folder locks nothing.
     */
    public function lock(MediaDirectoryId $id): void;

    /**
     * Locks every folder, and the creation of new ones, until the current transaction ends: a synchronization
     * runs alone.
     */
    public function lockAll(): void;

    /**
     * Whether another folder keeps its files in the same directory, which legacy let happen: changing the
     * directory of one would change the other's files.
     */
    public function existsAnotherInDirectory(MediaFolder $folder): bool;

    public function add(MediaFolder $folder): void;

    public function update(MediaFolder $folder): void;

    /**
     * Deletes the folder with every media it holds, but those legacy also linked to another folder.
     */
    public function delete(MediaDirectoryId $id): void;
}
