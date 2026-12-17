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

use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceChoiceCriteria;
use App\Shared\Domain\Collection;

interface ServiceChoiceRepository
{
    /**
     * One choice per regular service, enabled or not, on the lowest host id the actor can see among its direct links
     * to regular hosts, ordered by host name, then service name. For an actor whose access is restricted, a host is
     * seen through the (host, service) pairs the real-time ACL cache grants to one of their active Access Groups.
     * A host or a service without a name is never offered. Only the page the criteria's pagination asks for,
     * if any.
     *
     * @return Collection<ServiceChoice>
     */
    public function findAll(ServiceChoiceCriteria $criteria): Collection;

    /**
     * The number of choices {@see findAll()} offers for the criteria, whatever its pagination.
     */
    public function countAll(ServiceChoiceCriteria $criteria): int;
}
