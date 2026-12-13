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

namespace App\Monitoring\Application\Command;

use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Application\Command\NonTransactionalCommand;

/**
 * Schedules the same downtime on hosts and services, given one by one or through their host groups, service groups
 * and pollers. Nothing is written to a database: the engines are asked to schedule the downtimes.
 */
final readonly class ScheduleDowntimesCommand implements NonTransactionalCommand
{
    /**
     * @param list<MonitoredResourceId> $resources
     * @param list<int> $hostGroupIds
     * @param list<int> $serviceGroupIds
     * @param list<int> $pollerIds
     * @param bool $fixed false for a flexible downtime, which then needs a duration
     * @param int|null $duration in seconds; ignored for a fixed downtime, which lasts its whole window
     * @param bool $withServices whether the downtime of a host also applies to each of its services the actor may see
     * @param string $author the name the downtimes are signed with: the acting user's alias
     * @param ActingUser $actor whose ACL scope bounds the targets
     */
    public function __construct(
        public array $resources,
        public array $hostGroupIds,
        public array $serviceGroupIds,
        public array $pollerIds,
        public \DateTimeImmutable $startTime,
        public \DateTimeImmutable $endTime,
        public bool $fixed,
        public ?int $duration,
        public bool $withServices,
        public string $comment,
        public string $author,
        public ActingUser $actor,
    ) {
    }
}
