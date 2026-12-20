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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaFolderCriteria;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

final class FakeMediaFolderRepository implements MediaFolderRepository
{
    /** @var array<int, int> what {@see countMedia()} answers, by folder id */
    public array $mediaCounts = [];

    /** @var array<int, MediaUsage> what {@see findUsages()} answers, by folder id */
    public array $usages = [];

    /** @var ?\Throwable thrown by every write when set */
    public ?\Throwable $writeFailure = null;

    /** @var list<int> ids passed to {@see update()} */
    public array $updated = [];

    /** @var list<int> ids passed to {@see delete()} */
    public array $deleted = [];

    /** @var list<int> ids passed to {@see lock()} */
    public array $locked = [];

    /** @var list<int> ids passed to {@see findOneInUserFoldersForUpdate()} */
    public array $lockingReads = [];

    /** How many times {@see lockAll()} was called. */
    public int $lockedAll = 0;

    public ?OperationJournal $journal = null;

    /** The images {@see delete()} removes with their folder, when set. */
    public ?FakeMediaRepository $media = null;

    /** How many look-ups by name miss the folder still, as while another transaction has not committed it. */
    public int $hiddenFromLookups = 0;

    /** @var list<string> names taken by legacy folders that cannot be built, for {@see existsByName()} */
    public array $unbuildableNames = [];

    /** @var array<int, MediaFolder> */
    private array $stored = [];

    /** @var array<int, true> stored folders out of a restricted actor's image folders */
    private array $outOfRestrictedScope = [];

    private int $nextId = 500;

    public function store(MediaFolder $folder, bool $inRestrictedScope = true): void
    {
        $this->stored[$folder->id()->value] = $folder;
        if (! $inRestrictedScope) {
            $this->outOfRestrictedScope[$folder->id()->value] = true;
        }
    }

    public function find(int $id): ?MediaFolder
    {
        return $this->stored[$id] ?? null;
    }

    /**
     * @return list<MediaFolder>
     */
    public function all(): array
    {
        return array_values($this->stored);
    }

    /**
     * Every stored folder, whatever the criteria: the filters and the scope are SQL.
     */
    public function findAll(MediaFolderCriteria $criteria): \IteratorAggregate&\Countable
    {
        $this->journal?->recordRead('folders');
        $folders = array_values($this->stored);
        // as the SQL: by the name shown, compared without regard to case like the column collation, then by id
        usort($folders, static fn (MediaFolder $first, MediaFolder $second): int => [mb_strtolower($first->name->value), $first->id()->value] <=> [mb_strtolower($second->name->value), $second->id()->value]);

        return new Collection($folders, MediaFolder::class);
    }

    public function findOneInUserFolders(MediaDirectoryId $id, ActingUser $actor): ?MediaFolder
    {
        $this->journal?->recordRead("folder:{$id->value}");

        return $this->findInScope($id, $actor);
    }

    public function findOneInUserFoldersForUpdate(MediaDirectoryId $id, ActingUser $actor): ?MediaFolder
    {
        $this->journal?->recordRead("folder:{$id->value}");
        $this->lockingReads[] = $id->value;

        return $this->findInScope($id, $actor);
    }

    /**
     * Without regard to case, as the column collation compares.
     */
    public function findOneByName(MediaDirectory $name): ?MediaFolder
    {
        $this->journal?->recordRead("folder-named:{$name->value}");
        if ($this->hiddenFromLookups > 0) {
            $this->hiddenFromLookups--;

            return null;
        }

        // as the SQL: on the name or the directory, without regard to case, the oldest first
        $stored = $this->stored;
        ksort($stored);
        foreach ($stored as $folder) {
            if (in_array(mb_strtolower($name->value), [mb_strtolower($folder->name->value), mb_strtolower($folder->directory->value)], true)) {
                return $folder;
            }
        }

        return null;
    }

    public function countMedia(Collection $ids): array
    {
        $counts = [];
        foreach ($ids as $id) {
            $counts[$id->value] = $this->mediaCounts[$id->value] ?? 0;
        }

        return $counts;
    }

    public function findUsages(Collection $ids): Collection
    {
        $usages = [];
        foreach ($ids as $id) {
            $usages[$id->value] = $this->usages[$id->value] ?? new MediaUsage();
        }

        return new Collection($usages, MediaUsage::class);
    }

    public function lock(MediaDirectoryId $id): void
    {
        $this->locked[] = $id->value;
        $this->journal?->recordLock("db:lock-folder:{$id->value}");
    }

    public function lockAll(): void
    {
        $this->lockedAll++;
        $this->journal?->recordLock('db:lock-all-folders');
    }

    public function existsByName(MediaDirectory $name, ?MediaDirectoryId $except = null): bool
    {
        $this->journal?->recordRead("folder-name-taken:{$name->value}");

        // a lookup of its own, as the SQL: every folder, the ones that cannot be shown included
        $names = $this->unbuildableNames;
        foreach ($this->stored as $id => $folder) {
            if ($id === $except?->value) {
                continue;
            }
            $names[] = $folder->name->value;
            $names[] = $folder->directory->value;
        }

        return in_array(mb_strtolower($name->value), array_map(mb_strtolower(...), $names), true);
    }

    public function existsAnotherInDirectory(MediaFolder $folder): bool
    {
        foreach ($this->stored as $id => $stored) {
            if ($id !== $folder->id()->value && $stored->directory->value === $folder->directory->value) {
                return true;
            }
        }

        return false;
    }

    public function add(MediaFolder $folder): void
    {
        $this->failIfAsked();
        $id = $this->nextId++;
        $property = new \ReflectionProperty(AggregateRoot::class, 'id');
        $property->setValue($folder, new MediaDirectoryId($id));
        $this->stored[$id] = $folder;
        $this->journal?->record("db:add-folder:{$folder->name->value}");
    }

    public function update(MediaFolder $folder): void
    {
        $this->failIfAsked();
        $this->stored[$folder->id()->value] = $folder;
        $this->updated[] = $folder->id()->value;
        $this->journal?->record("db:update-folder:{$folder->id()->value}");
    }

    public function delete(MediaDirectoryId $id): void
    {
        $this->failIfAsked();
        unset($this->stored[$id->value]);
        // as the database: the folder goes with its images
        $this->media?->deleteInFolder($id);
        $this->deleted[] = $id->value;
        $this->journal?->record("db:delete-folder:{$id->value}");
    }

    private function findInScope(MediaDirectoryId $id, ActingUser $actor): ?MediaFolder
    {
        $folder = $this->stored[$id->value] ?? null;
        if (! $folder instanceof MediaFolder || $folder->isSystem()) {
            return null;
        }

        if (! $actor->hasUnrestrictedResourceAccess() && isset($this->outOfRestrictedScope[$id->value])) {
            return null;
        }

        return $folder;
    }

    private function failIfAsked(): void
    {
        if ($this->writeFailure instanceof \Throwable) {
            throw $this->writeFailure;
        }
    }
}
