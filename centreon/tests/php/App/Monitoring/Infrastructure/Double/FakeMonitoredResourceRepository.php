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

namespace Tests\App\Monitoring\Infrastructure\Double;

use App\Monitoring\Domain\Model\Resource\MonitoredGroupTypeEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
use App\Monitoring\Domain\Repository\MonitoredResourceRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

final class FakeMonitoredResourceRepository implements MonitoredResourceRepository
{
    /** @var list<list<MonitoredResourceId>> the ids asked by each findAccessible() call, in order */
    public array $lookups = [];

    /** @var list<array{string, MonitoredGroupTypeEnum, list<int>}> each group lookup, in order: its method, the kind and ids of groups */
    public array $groupLookups = [];

    /** @var list<list<int>> the host ids asked by each findServicesOfHosts() call, in order */
    public array $serviceLookups = [];

    /** @var list<int> the limit given to each findGroupMembers() and findServicesOfHosts() call, in order */
    public array $limits = [];

    /** when set, findGroupMembers() finds nothing, as if the groups were emptied once checked */
    public bool $groupsEmptied = false;

    /** @var list<ActingUser> the actor of each findAccessible() call, in order */
    public array $actors = [];

    /** @var array<string, MonitoredResource> the monitored resources, indexed by "<host id>:<service id>" */
    private array $resources = [];

    /** @var array<string, true> the resources hidden from an actor whose access is restricted */
    private array $outOfRestrictedScope = [];

    /** @var array<value-of<MonitoredGroupTypeEnum>, array<int, list<string>>> the keys of the resources of each group */
    private array $members = ['host_group' => [], 'service_group' => [], 'poller' => []];

    public function add(MonitoredResource $resource, bool $inRestrictedScope = true): void
    {
        $key = $this->key($resource->id);
        $this->resources[$key] = $resource;
        if (! $inRestrictedScope) {
            $this->outOfRestrictedScope[$key] = true;
        }
    }

    public function findAccessible(Collection $ids, ActingUser $actor): Collection
    {
        $this->lookups[] = array_values($ids->toArray());
        $this->actors[] = $actor;

        $found = new Collection([], MonitoredResource::class);
        foreach ($ids as $id) {
            $key = $this->key($id);
            if (! isset($this->resources[$key])) {
                continue;
            }

            if (! $actor->hasUnrestrictedResourceAccess() && isset($this->outOfRestrictedScope[$key])) {
                continue;
            }

            $found->add($this->resources[$key]);
        }

        return $found;
    }

    /**
     * Every stored host: the listing's filters are SQL, pinned by the repository's integration test.
     */
    public function findHosts(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable
    {
        return new Collection(array_values(array_filter($this->resources, static fn (MonitoredResource $resource): bool => $resource->isHost())), MonitoredResource::class);
    }

    /**
     * Every stored service: the listing's filters are SQL, pinned by the repository's integration test.
     */
    public function findServices(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable
    {
        return new Collection(array_values(array_filter($this->resources, static fn (MonitoredResource $resource): bool => ! $resource->isHost())), MonitoredResource::class);
    }

    /**
     * Adds a stored resource to a host group, a service group or a poller.
     */
    public function addMember(MonitoredGroupTypeEnum $type, int $groupId, MonitoredResource $resource): void
    {
        $this->members[$type->value][$groupId][] = $this->key($resource->id);
    }

    public function findGroupsWithMembers(MonitoredGroupTypeEnum $type, array $groupIds, ActingUser $actor): array
    {
        $this->groupLookups[] = ['findGroupsWithMembers', $type, $groupIds];

        return array_values(array_filter(
            $groupIds,
            fn (int $groupId): bool => $this->visibleMembers($type, [$groupId], $actor) !== [],
        ));
    }

    /**
     * The stored resources of the groups, each once, in the order they were added to them.
     */
    public function findGroupMembers(MonitoredGroupTypeEnum $type, array $groupIds, ActingUser $actor, int $limit): Collection
    {
        $this->groupLookups[] = ['findGroupMembers', $type, $groupIds];
        $this->limits[] = $limit;

        $members = $this->groupsEmptied ? [] : $this->visibleMembers($type, $groupIds, $actor);

        return new Collection(array_slice($members, 0, $limit), MonitoredResource::class);
    }

    /**
     * The stored services of the hosts, in the order they were added. The module hosts are SQL, pinned by the
     * repository's integration test.
     */
    public function findServicesOfHosts(Collection $hostIds, ActingUser $actor, int $limit): Collection
    {
        $ids = array_values(array_map(static fn (object $id): int => $id->value, $hostIds->toArray()));
        $this->serviceLookups[] = $ids;
        $this->limits[] = $limit;

        $found = [];
        foreach ($this->resources as $key => $resource) {
            if ($resource->isHost()) {
                continue;
            }
            if (! in_array($resource->id->hostId, $ids, true)) {
                continue;
            }
            if (! $this->isVisible($key, $actor)) {
                continue;
            }
            $found[] = $resource;
        }

        return new Collection(array_slice($found, 0, $limit), MonitoredResource::class);
    }

    /**
     * @param list<int> $groupIds
     *
     * @return list<MonitoredResource>
     */
    private function visibleMembers(MonitoredGroupTypeEnum $type, array $groupIds, ActingUser $actor): array
    {
        $found = [];
        foreach ($groupIds as $groupId) {
            foreach ($this->members[$type->value][$groupId] ?? [] as $key) {
                if ($this->isVisible($key, $actor)) {
                    $found[$key] = $this->resources[$key];
                }
            }
        }

        return array_values($found);
    }

    private function isVisible(string $key, ActingUser $actor): bool
    {
        if ($actor->hasUnrestrictedResourceAccess()) {
            return true;
        }

        return ! isset($this->outOfRestrictedScope[$key]);
    }

    private function key(MonitoredResourceId $id): string
    {
        return $id->hostId . ':' . $id->serviceId;
    }
}
