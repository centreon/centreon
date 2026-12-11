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

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceGroupCriteria;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

interface ServiceGroupRepository
{
    /**
     * Service groups, disabled ones included, in the criteria's sort order, then by id. Only the service groups
     * the criteria's access scope allows are listed. Partially hydrated: their services and service templates are
     * left empty.
     *
     * @return \IteratorAggregate<int, ServiceGroup>&\Countable
     */
    public function findAll(ServiceGroupCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * Every requested id's name, disabled groups included, whatever the actor's scope. An id absent from the
     * result does not exist, or has no name.
     *
     * @param Collection<ServiceGroupId> $ids
     *
     * @return Collection<ServiceGroupName> indexed by service group id
     */
    public function findNamesByIds(Collection $ids): Collection;

    /**
     * Disabled groups included; null when the id is unknown, the group has no name, or the actor's scope does not
     * allow it. Its services are its rows linking a regular service on a regular host, its service templates the rows
     * linking a service template on a host template: the other rows of the group are left out.
     */
    public function findOne(ServiceGroupId $id, ActingUser $actor): ?ServiceGroup;

    /**
     * Whether a service group already has this name, compared with the column's collation.
     */
    public function isNameUsed(ServiceGroupName $name): bool;

    /**
     * Persists a new group with its service and service template rows, and gives it its id.
     */
    public function add(ServiceGroup $serviceGroup): void;

    /**
     * The pollers whose configuration holds the group, none while it is disabled: those of the enabled hosts that carry
     * its enabled services, the enabled services inheriting its enabled service templates, or that belong to the
     * enabled host groups of its enabled host group services.
     *
     * @return Collection<PollerId>
     */
    public function findPollerIdsToFlag(ServiceGroupId $id): Collection;

    /**
     * Whether a service group other than the given one has this name, compared with the column's collation.
     */
    public function isNameUsedByAnotherGroup(ServiceGroupName $name, ServiceGroupId $id): bool;

    /**
     * Persists the group's values, a stored empty value kept for an unset one, and makes its service and service
     * template rows match it: every copy of a row it no longer has is deleted, a row it gained is inserted, and its
     * other rows are left as they are.
     */
    public function update(ServiceGroup $serviceGroup): void;

    /**
     * The pollers of {@see findPollerIdsToFlag()}, computed as if the group were enabled.
     *
     * @return Collection<PollerId>
     */
    public function findPollerIdsToFlagWhateverItsStatus(ServiceGroupId $id): Collection;

    /**
     * Deletes the group with every row relating to it, and every service dependency it was the last parent service
     * group of.
     */
    public function remove(ServiceGroup $serviceGroup): void;
}
