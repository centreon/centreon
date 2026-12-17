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
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
use App\Monitoring\Domain\Repository\MonitoredResourceRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

/**
 * Answers as the repository it wraps, except that the groups are emptied once they were checked a number of times:
 * once, they change between the validation of a request and its handling; twice, between the handler's check and
 * the loading of their resources.
 */
final class GroupsEmptiedAfterChecksResourceRepository implements MonitoredResourceRepository
{
    private int $groupChecks = 0;

    public function __construct(
        private readonly MonitoredResourceRepository $repository,
        private readonly int $checksBeforeEmptied,
    ) {
    }

    public function findAccessible(Collection $ids, ActingUser $actor): Collection
    {
        return $this->repository->findAccessible($ids, $actor);
    }

    public function findHosts(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable
    {
        return $this->repository->findHosts($criteria);
    }

    public function findServices(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable
    {
        return $this->repository->findServices($criteria);
    }

    public function findGroupsWithMembers(MonitoredGroupTypeEnum $type, array $groupIds, ActingUser $actor): array
    {
        return ++$this->groupChecks <= $this->checksBeforeEmptied ? $this->repository->findGroupsWithMembers($type, $groupIds, $actor) : [];
    }

    public function findGroupMembers(MonitoredGroupTypeEnum $type, array $groupIds, ActingUser $actor, int $limit): Collection
    {
        return $this->groupChecks >= $this->checksBeforeEmptied ? new Collection([], MonitoredResource::class) : $this->repository->findGroupMembers($type, $groupIds, $actor, $limit);
    }

    public function findServicesOfHosts(Collection $hostIds, ActingUser $actor, int $limit): Collection
    {
        return $this->repository->findServicesOfHosts($hostIds, $actor, $limit);
    }
}
