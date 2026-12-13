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

use App\Monitoring\Domain\Model\Resource\MonitoredGroup;
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;

/**
 * The host groups, service groups and pollers a downtime can be scheduled on: only those holding at least one
 * enabled resource the actor may see, since scheduling on them would otherwise do nothing.
 */
interface MonitoredGroupRepository
{
    /**
     * The host groups the criteria's access scope allows, holding at least one enabled host it allows, by name
     * then id.
     *
     * @return \IteratorAggregate<int, MonitoredGroup>&\Countable
     */
    public function findHostGroups(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * The service groups the criteria's access scope allows, holding at least one enabled service it allows, by
     * name then id.
     *
     * @return \IteratorAggregate<int, MonitoredGroup>&\Countable
     */
    public function findServiceGroups(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * The pollers the criteria's access scope allows, monitoring at least one enabled host it allows, by name then
     * id.
     *
     * @return \IteratorAggregate<int, MonitoredGroup>&\Countable
     */
    public function findPollers(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable;
}
