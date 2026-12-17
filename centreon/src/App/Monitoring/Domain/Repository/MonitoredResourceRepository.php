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

namespace App\Monitoring\Domain\Repository;

use App\Monitoring\Domain\Model\Resource\MonitoredGroupTypeEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

interface MonitoredResourceRepository
{
    /**
     * The requested hosts and services the engines currently monitor, enabled, that the actor may see. A
     * requested id absent from the result is unknown, disabled, or out of the actor's scope.
     *
     * @param Collection<MonitoredResourceId> $ids
     *
     * @return Collection<MonitoredResource>
     */
    public function findAccessible(Collection $ids, ActingUser $actor): Collection;

    /**
     * The enabled hosts the criteria's access scope allows, by name then id. The module hosts (`_Module_*`), which
     * carry meta services, business activities and the like, are left out.
     *
     * @return \IteratorAggregate<int, MonitoredResource>&\Countable
     */
    public function findHosts(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * The enabled services of enabled hosts the criteria's access scope allows, by host name, service name,
     * then ids.
     *
     * @return \IteratorAggregate<int, MonitoredResource>&\Countable
     */
    public function findServices(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * Among the requested host groups, service groups or pollers, those the actor may see that hold at least one
     * resource {@see findGroupMembers()} would return.
     *
     * @param list<int> $groupIds
     *
     * @return list<int>
     */
    public function findGroupsWithMembers(MonitoredGroupTypeEnum $type, array $groupIds, ActingUser $actor): array;

    /**
     * The resources of the requested groups the actor may see, those groups visible to the actor too, each once, by
     * name then ids, at most $limit of them:
     * - of host groups, their enabled hosts, the module hosts left out;
     * - of service groups, their enabled services of enabled hosts, meta services and business activities included
     *   since the group names them;
     * - of pollers, the enabled hosts they monitor, the module hosts left out, a deleted poller holding none.
     *
     * @param list<int> $groupIds
     * @param positive-int $limit a caller refusing more than N resources asks N + 1, so as to know there are more
     *
     * @return Collection<MonitoredResource>
     */
    public function findGroupMembers(MonitoredGroupTypeEnum $type, array $groupIds, ActingUser $actor, int $limit): Collection;

    /**
     * The enabled services of the requested hosts, those hosts enabled, that the actor may see by their own ACL row,
     * by host name, service description, then ids, at most $limit of them. The services of the module hosts are left
     * out.
     *
     * @param Collection<HostId> $hostIds
     * @param positive-int $limit
     *
     * @return Collection<MonitoredResource>
     */
    public function findServicesOfHosts(Collection $hostIds, ActingUser $actor, int $limit): Collection;
}
