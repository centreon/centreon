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

namespace Tests\App\ActivityLogging\Infrastructure\Double;

use App\ActivityLogging\Domain\Aggregate\ServiceParent;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Repository\ServiceParentRepository;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\Shared\Domain\Collection;

final class FakeServiceParentRepository implements ServiceParentRepository
{
    /**
     * @param array<int, ServiceParent> $parents by service id
     * @param array<int, string> $hostNames by host id
     * @param array<int, string> $hostGroupNames by host group id
     */
    public function __construct(
        public array $parents = [],
        public array $hostNames = [],
        public array $hostGroupNames = [],
    ) {
    }

    public function findLatestParents(Collection $serviceIds): Collection
    {
        $parents = [];
        foreach ($serviceIds as $serviceId) {
            if (isset($this->parents[$serviceId->value])) {
                $parents[$serviceId->value] = $this->parents[$serviceId->value];
            }
        }

        return new Collection($parents, ServiceParent::class);
    }

    public function findStoredHostNames(Collection $ids): Collection
    {
        return $this->namesOf(array_map(static fn (HostId $id): int => $id->value, $ids->toArray()), $this->hostNames);
    }

    public function findStoredHostGroupNames(Collection $ids): Collection
    {
        return $this->namesOf(array_map(static fn (HostGroupId $id): int => $id->value, $ids->toArray()), $this->hostGroupNames);
    }

    /**
     * @param array<int> $ids
     * @param array<int, string> $knownNames
     *
     * @return Collection<TargetName>
     */
    private function namesOf(array $ids, array $knownNames): Collection
    {
        $names = [];
        foreach ($ids as $id) {
            if (isset($knownNames[$id])) {
                $names[$id] = new TargetName($knownNames[$id]);
            }
        }

        return new Collection($names, TargetName::class);
    }
}
