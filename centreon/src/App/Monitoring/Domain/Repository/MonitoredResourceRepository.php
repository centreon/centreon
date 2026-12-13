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

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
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
}
