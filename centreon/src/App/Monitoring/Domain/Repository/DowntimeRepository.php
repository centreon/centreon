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

use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeId;
use App\Monitoring\Domain\Repository\Criteria\DowntimeCriteria;
use App\Security\Domain\Aggregate\ActingUser;

interface DowntimeRepository
{
    /**
     * The downtimes, history included, on enabled hosts and services that the criteria's access scope allows, in
     * the criteria's sort order, then by id, most recent first.
     *
     * @return \IteratorAggregate<int, Downtime>&\Countable
     */
    public function findAll(DowntimeCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * Null when the downtime is unknown, or on a resource that is disabled or that the actor may not see.
     */
    public function findOne(DowntimeId $id, ActingUser $actor): ?Downtime;
}
