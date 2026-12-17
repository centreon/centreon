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

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaCriteria;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

final class FakeMediaRepository implements MediaRepository
{
    /** @var list<int> ids of the media that exist */
    public array $existingIds = [];

    /** @var array<int, Media> the media {@see findByIds()} returns, indexed by id */
    public array $media = [];

    /** @var list<list<int>> the ids asked to {@see findByIds()}, one list per call */
    public array $receivedIds = [];

    /** @var array<int, MediaUsage> what {@see findUsages()} answers, by media id */
    public array $usages = [];

    /** @var ?\Throwable thrown by every write when set */
    public ?\Throwable $writeFailure = null;

    /** @var list<int> ids passed to {@see update()} */
    public array $updated = [];

    /** @var list<int> the folder each {@see update()} moved the media from */
    public array $updatedFrom = [];

    /** @var list<int> ids passed to {@see delete()} */
    public array $deleted = [];

    public int $danglingLinksCleanups = 0;

    /** @var array<int, list<int>> by media id, the other folders legacy linked it to */
    public array $extraLinks = [];

    /** @var list<int> ids passed to {@see findOneInUserFoldersForUpdate()} */
    public array $lockingReads = [];

    public ?OperationJournal $journal = null;

    /** @var (\Closure(self): void)|null what another write does right after {@see findFolderIdOf()}, before the locks */
    public ?\Closure $afterFolderLookup = null;

    /** @var array<int, Media> the media of the image management, indexed by id */
    private array $stored = [];

    /** @var array<int, true> stored media hidden from an actor whose access is restricted */
    private array $outOfRestrictedScope = [];

    /** @var array<int, array{int, string}> folder id and file name of each stored media as last written, as a database row would hold them */
    private array $rows = [];

    private int $nextId = 1000;

    /**
     * Seeds a media that already has its id.
     */
    public function store(Media $media, bool $inRestrictedScope = true): void
    {
        $this->stored[$media->id()->value] = $media;
        $this->rows[$media->id()->value] = [$media->directoryId->value, $media->name->value];
        if (! $inRestrictedScope) {
            $this->outOfRestrictedScope[$media->id()->value] = true;
        }
    }

    public function find(int $id): ?Media
    {
        return $this->stored[$id] ?? null;
    }

    /**
     * @return list<Media>
     */
    public function all(): array
    {
        return array_values($this->stored);
    }

    public function findFolderIdsOf(MediaId $id): Collection
    {
        $this->journal?->recordRead("folder-of:{$id->value}");
        $row = $this->rows[$id->value] ?? null;
        $folderIds = $row === null ? [] : [new MediaDirectoryId($row[0]), ...array_map(static fn (int $folderId): MediaDirectoryId => new MediaDirectoryId($folderId), $this->extraLinks[$id->value] ?? [])];
        usort($folderIds, static fn (MediaDirectoryId $first, MediaDirectoryId $second): int => $first->value <=> $second->value);
        if ($this->afterFolderLookup instanceof \Closure) {
            ($this->afterFolderLookup)($this);
        }

        return new Collection($folderIds, MediaDirectoryId::class);
    }

    /**
     * Forgets the media of a folder, as deleting the folder does in the database.
     */
    public function deleteInFolder(MediaDirectoryId $folderId): void
    {
        foreach ($this->rows as $id => [$rowFolderId]) {
            if ($rowFolderId === $folderId->value) {
                unset($this->stored[$id], $this->rows[$id]);
            }
        }
    }

    public function existsOne(MediaId $id): bool
    {
        return in_array($id->value, $this->existingIds, true);
    }

    /**
     * Every stored media, whatever the criteria: the filters and the scope are SQL, pinned by the
     * repository's integration test.
     */
    public function findAll(MediaCriteria $criteria): \IteratorAggregate&\Countable
    {
        $this->journal?->recordRead('media');

        return new Collection(array_values($this->stored), Media::class);
    }

    public function findByIds(Collection $ids): Collection
    {
        $idValues = array_values(array_map(static fn (MediaId $id): int => $id->value, $ids->toArray()));
        $this->receivedIds[] = $idValues;

        return new Collection(array_intersect_key($this->media, array_flip($idValues)), Media::class);
    }

    public function findOneInUserFolders(MediaId $id, ActingUser $actor): ?Media
    {
        $this->journal?->recordRead("media:{$id->value}");

        return $this->findInScope($id, $actor);
    }

    public function findOneInUserFoldersForUpdate(MediaId $id, ActingUser $actor): ?Media
    {
        $this->journal?->recordRead("media:{$id->value}");
        $this->lockingReads[] = $id->value;

        return $this->findInScope($id, $actor);
    }

    public function findOneByName(MediaDirectoryId $folderId, MediaName $name): ?Media
    {
        $this->journal?->recordRead("media-named:{$folderId->value}/{$name->value}");
        // read from the rows as written, not from the media a handler may have changed since
        foreach ($this->rows as $id => [$rowFolderId, $rowName]) {
            if ($rowFolderId === $folderId->value && $rowName === $name->value) {
                return $this->stored[$id];
            }
        }

        return null;
    }

    public function findUsages(Collection $ids): Collection
    {
        $usages = [];
        foreach ($ids as $id) {
            $usages[$id->value] = $this->usages[$id->value] ?? new MediaUsage();
        }

        return new Collection($usages, MediaUsage::class);
    }

    public function add(Media $media): void
    {
        $this->failIfAsked();
        $id = $this->nextId++;
        $property = new \ReflectionProperty(AggregateRoot::class, 'id');
        $property->setValue($media, new MediaId($id));
        $this->stored[$id] = $media;
        $this->rows[$id] = [$media->directoryId->value, $media->name->value];
        $this->journal?->record("db:add:{$media->directory->value}/{$media->name->value}");
    }

    public function update(Media $media, MediaDirectoryId $fromFolderId): void
    {
        $this->failIfAsked();
        $this->stored[$media->id()->value] = $media;
        $this->rows[$media->id()->value] = [$media->directoryId->value, $media->name->value];
        $this->updated[] = $media->id()->value;
        $this->updatedFrom[] = $fromFolderId->value;
        $this->journal?->record("db:update:{$media->id()->value}");
    }

    /**
     * As the database: only the link to that folder goes, the media with its last link.
     */
    public function delete(MediaId $id, MediaDirectoryId $folderId): void
    {
        $this->failIfAsked();
        $otherLinks = array_values(array_diff($this->extraLinks[$id->value] ?? [], [$folderId->value]));
        $rowFolderId = $this->rows[$id->value][0] ?? null;
        if ($otherLinks !== [] || $rowFolderId !== $folderId->value) {
            $nextFolderId = $otherLinks[0] ?? null;
            if ($rowFolderId === $folderId->value && $nextFolderId !== null) {
                $this->rows[$id->value][0] = $nextFolderId;
                array_shift($otherLinks);
            }
            $this->extraLinks[$id->value] = $otherLinks;
            $this->journal?->record("db:unlink:{$id->value}/{$folderId->value}");

            return;
        }

        unset($this->stored[$id->value], $this->rows[$id->value], $this->extraLinks[$id->value]);
        $this->deleted[] = $id->value;
        $this->journal?->record("db:delete:{$id->value}");
    }

    public function deleteDanglingFolderLinks(): int
    {
        $this->danglingLinksCleanups++;

        return 0;
    }

    private function findInScope(MediaId $id, ActingUser $actor): ?Media
    {
        $media = $this->stored[$id->value] ?? null;
        if (! $media instanceof Media || $media->directory->isSystem() || $media->folderName->isSystem()) {
            return null;
        }

        if (! $actor->hasUnrestrictedResourceAccess() && isset($this->outOfRestrictedScope[$id->value])) {
            return null;
        }

        return $media;
    }

    private function failIfAsked(): void
    {
        if ($this->writeFailure instanceof \Throwable) {
            throw $this->writeFailure;
        }
    }
}
