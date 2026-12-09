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

namespace App\ActivityLogging\Domain\Repository;

use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActivityLogId;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Repository\Criteria\ActivityLogCriteria;
use App\Shared\Domain\Collection;

interface ActivityLogRepository
{
    public function add(ActivityLog ...$activityLogs): void;

    public function count(): int;

    /**
     * The log with its details in the order they were recorded; null when it does not exist or is not
     * kept by the same base filters as findAll.
     */
    public function find(ActivityLogId $id): ?ActivityLog;

    /**
     * Every log of the same target (same id, any stored token of its type) kept by the same base filters
     * as findAll, oldest first (date, then id), up to and including the given log, with their details in
     * the order they were recorded.
     *
     * @return Collection<ActivityLog>
     */
    public function findHistory(ActivityLog $log): Collection;

    /**
     * One page of the logs matching the criteria, most recent first unless sorted otherwise. Only the logs
     * of an identified target, with a known type and a known action, are read; no total is computed.
     * The logs come without their details.
     *
     * @return Collection<ActivityLog>
     */
    public function findAll(ActivityLogCriteria $criteria): Collection;

    /**
     * The distinct contacts who made at least one of the logs kept by the same base filters as findAll;
     * changes made by the system have no contact and are left out.
     *
     * @return Collection<ActorId>
     */
    public function findActorIds(): Collection;
}
