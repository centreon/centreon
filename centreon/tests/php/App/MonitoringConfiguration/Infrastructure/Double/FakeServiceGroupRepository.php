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

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceGroupCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceGroupRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

final class FakeServiceGroupRepository implements ServiceGroupRepository
{
    /** the criteria received by the last findAll() call */
    public ?ServiceGroupCriteria $receivedCriteria = null;

    /** @var \IteratorAggregate<int, ServiceGroup>&\Countable */
    public \IteratorAggregate&\Countable $result;

    /** @var array<int, string> names indexed by service group id, what findNamesByIds() knows */
    public array $names = [];

    /** @var array<int, ServiceGroup> what findOne() knows, indexed by id */
    public array $stored = [];

    /** @var list<int> ids of stored groups findOne() hides from an actor whose access is restricted */
    public array $outOfRestrictedScopeIds = [];

    /** @var list<ServiceGroup> what add() stored, in order */
    public array $added = [];

    public int $nextId = 1;

    /** @var array<int, list<int>> poller ids indexed by service group id, what findPollerIdsToFlag() knows */
    public array $pollerIdsToFlag = [];

    /** @var array<int, list<int>> poller ids indexed by service group id, what findPollerIdsToFlagWhateverItsStatus() knows */
    public array $pollerIdsToFlagWhateverItsStatus = [];

    /** @var array<int, list<int>> poller ids indexed by service group id, what findPollerIdsToFlag() knows once update() ran */
    public array $pollerIdsToFlagAfterUpdate = [];

    /** @var list<ServiceGroup> what update() stored, in order */
    public array $updated = [];

    /** @var list<ServiceGroup> what remove() deleted, in order */
    public array $removed = [];

    public function __construct()
    {
        $this->result = new Collection([], ServiceGroup::class);
    }

    public function findAll(ServiceGroupCriteria $criteria): \IteratorAggregate&\Countable
    {
        $this->receivedCriteria = $criteria;

        return $this->result;
    }

    public function findNamesByIds(Collection $ids): Collection
    {
        $names = [];
        foreach ($ids as $id) {
            if (isset($this->names[$id->value])) {
                $names[$id->value] = new ServiceGroupName($this->names[$id->value]);
            }
        }

        return new Collection($names, ServiceGroupName::class);
    }

    public function findOne(ServiceGroupId $id, ActingUser $actor): ?ServiceGroup
    {
        if (! $actor->hasUnrestrictedResourceAccess() && in_array($id->value, $this->outOfRestrictedScopeIds, true)) {
            return null;
        }

        return $this->stored[$id->value] ?? null;
    }

    /**
     * Case-insensitive, as the column's collation.
     */
    public function isNameUsed(ServiceGroupName $name): bool
    {
        $names = [
            ...array_values($this->names),
            ...array_map(static fn (ServiceGroup $group): string => $group->name->value, [...array_values($this->stored), ...$this->added]),
        ];

        return in_array(mb_strtolower($name->value), array_map(mb_strtolower(...), $names), true);
    }

    public function add(ServiceGroup $serviceGroup): void
    {
        $property = new \ReflectionProperty(AggregateRoot::class, 'id');
        $property->setValue($serviceGroup, new ServiceGroupId($this->nextId++));
        $this->added[] = $serviceGroup;
    }

    public function findPollerIdsToFlag(ServiceGroupId $id): Collection
    {
        return new Collection(
            array_map(static fn (int $pollerId): PollerId => new PollerId($pollerId), $this->pollerIdsToFlag[$id->value] ?? []),
            PollerId::class,
        );
    }

    /**
     * Case-insensitive, as the column's collation.
     */
    public function isNameUsedByAnotherGroup(ServiceGroupName $name, ServiceGroupId $id): bool
    {
        $names = $this->names;
        foreach ($this->stored as $storedId => $group) {
            $names[$storedId] = $group->name->value;
        }
        unset($names[$id->value]);

        return in_array(mb_strtolower($name->value), array_map(mb_strtolower(...), array_values($names)), true);
    }

    public function update(ServiceGroup $serviceGroup): void
    {
        $id = $serviceGroup->id()->value;
        $this->updated[] = $serviceGroup;
        $this->stored[$id] = $serviceGroup;
        if (isset($this->pollerIdsToFlagAfterUpdate[$id])) {
            $this->pollerIdsToFlag[$id] = $this->pollerIdsToFlagAfterUpdate[$id];
        }
    }

    public function findPollerIdsToFlagWhateverItsStatus(ServiceGroupId $id): Collection
    {
        return new Collection(
            array_map(static fn (int $pollerId): PollerId => new PollerId($pollerId), $this->pollerIdsToFlagWhateverItsStatus[$id->value] ?? []),
            PollerId::class,
        );
    }

    public function remove(ServiceGroup $serviceGroup): void
    {
        $this->removed[] = $serviceGroup;
        unset($this->stored[$serviceGroup->id()->value], $this->pollerIdsToFlag[$serviceGroup->id()->value]);
    }
}
