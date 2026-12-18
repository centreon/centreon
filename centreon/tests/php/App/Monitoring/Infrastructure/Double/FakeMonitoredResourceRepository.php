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

    /** @var list<ActingUser> the actor of each findAccessible() call, in order */
    public array $actors = [];

    /** @var array<string, MonitoredResource> the monitored resources, indexed by "<host id>:<service id>" */
    private array $resources = [];

    /** @var array<string, true> the resources hidden from an actor whose access is restricted */
    private array $outOfRestrictedScope = [];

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

    private function key(MonitoredResourceId $id): string
    {
        return $id->hostId . ':' . $id->serviceId;
    }
}
