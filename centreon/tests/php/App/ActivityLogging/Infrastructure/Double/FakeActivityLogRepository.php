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

use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActivityLogId;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Repository\ActivityLogRepository;
use App\ActivityLogging\Domain\Repository\Criteria\ActivityLogCriteria;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;

final class FakeActivityLogRepository implements ActivityLogRepository
{
    /** @var array<int, ActivityLog> */
    public array $activityLogs = [];

    /** @var list<ActivityLogCriteria> */
    public array $requestedCriteria = [];

    /** @var list<ActivityLog> the logs whose history was read */
    public array $requestedHistories = [];

    public function add(ActivityLog ...$activityLogs): void
    {
        foreach ($activityLogs as $activityLog) {
            do {
                $id = mt_rand();
            } while (isset($this->activityLogs[$id]));

            $reflection = new \ReflectionProperty($activityLog, 'id');
            $reflection->setAccessible(true);
            $reflection->setValue($activityLog, new ActivityLogId($id));

            $this->activityLogs[$id] = $activityLog;
        }
    }

    /**
     * @param array<ActivityLog> $activityLogs
     */
    public function addMultiple(array $activityLogs): void
    {
        foreach ($activityLogs as $activityLog) {
            $this->add($activityLog);
        }
    }

    public function count(): int
    {
        return count($this->activityLogs);
    }

    public function find(ActivityLogId $id): ?ActivityLog
    {
        return $this->activityLogs[$id->value] ?? null;
    }

    /**
     * The stored logs of the same target id and type, oldest first (date, then id), up to and including
     * the log, like the real read.
     */
    public function findHistory(ActivityLog $log): Collection
    {
        $this->requestedHistories[] = $log;
        $history = array_filter(
            $this->activityLogs,
            static fn (ActivityLog $entry): bool => $entry->target->id->value === $log->target->id->value
                && $entry->target->type === $log->target->type
                && [$entry->performedAt, $entry->id()->value] <= [$log->performedAt, $log->id()->value],
        );
        usort($history, static fn (ActivityLog $left, ActivityLog $right): int => [$left->performedAt, $left->id()->value] <=> [$right->performedAt, $right->id()->value]);

        return new Collection($history, ActivityLog::class);
    }

    /**
     * The stored logs in the order they were added, unfiltered (the filters are the SQL's, pinned by the
     * repository's integration test), but cut to the requested page like the real read.
     */
    public function findAll(ActivityLogCriteria $criteria): Collection
    {
        $this->requestedCriteria[] = $criteria;
        $logs = array_values($this->activityLogs);
        $pagination = $criteria->getPagination();
        if ($pagination instanceof Pagination) {
            $logs = array_slice($logs, $pagination->getOffset(), $pagination->itemsPerPage);
        }

        return new Collection($logs, ActivityLog::class);
    }

    /**
     * The distinct actors of the stored logs, system changes left out like the real read.
     */
    public function findActorIds(): Collection
    {
        $actorIds = [];
        foreach ($this->activityLogs as $activityLog) {
            if ($activityLog->actor !== null) {
                $actorIds[$activityLog->actor->id->value] = $activityLog->actor->id;
            }
        }

        return new Collection(array_values($actorIds), ActorId::class);
    }
}
