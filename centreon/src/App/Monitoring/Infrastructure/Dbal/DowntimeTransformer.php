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

namespace App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeId;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Builds a downtime from a row of the listing query. The broker stores a host downtime with a service id of 0, and a
 * time it has not reached yet or never set (an actual start or end, a deletion, even its window) as null or 0.
 *
 * @phpstan-import-type DowntimeRowTypeAlias from DbalDowntimeRepository
 *
 * @implements TransformerInterface<DowntimeRowTypeAlias, Downtime>
 */
final readonly class DowntimeTransformer implements TransformerInterface
{
    /**
     * @param DowntimeRowTypeAlias $from
     */
    public function transform(mixed $from): Downtime
    {
        $serviceId = (int) $from['service_id'];
        $isOnHost = $serviceId === 0;
        $internalId = (int) $from['internal_id'];
        $pollerId = (int) $from['poller_id'];

        return new Downtime(
            id: new DowntimeId((int) $from['downtime_id']),
            internalId: $internalId > 0 ? $internalId : null,
            resource: new MonitoredResource(
                id: new MonitoredResourceId((int) $from['host_id'], $isOnHost ? null : $serviceId),
                hostName: $from['host_name'],
                serviceDescription: $isOnHost ? null : (string) $from['service_description'],
                pollerId: (int) $from['host_poller_id'],
                serviceDisplayName: $isOnHost ? null : $this->nullIfEmpty($from['service_display_name']),
            ),
            pollerId: $pollerId > 0 ? $pollerId : null,
            author: $this->nullIfEmpty($from['author']),
            comment: $from['comment_data'],
            entryTime: $this->timeIfSet($from['entry_time']),
            startTime: $this->timeIfSet($from['start_time']),
            endTime: $this->timeIfSet($from['end_time']),
            actualStartTime: $this->timeIfSet($from['actual_start_time']),
            actualEndTime: $this->timeIfSet($from['actual_end_time']),
            deletionTime: $this->timeIfSet($from['deletion_time']),
            duration: max(0, (int) $from['duration']),
            fixed: (int) $from['fixed'] === 1,
            started: (int) $from['started'] === 1,
            cancelled: (int) $from['cancelled'] === 1,
        );
    }

    private function time(int|string|null $timestamp): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@' . (int) $timestamp);
    }

    private function timeIfSet(int|string|null $timestamp): ?\DateTimeImmutable
    {
        return (int) $timestamp > 0 ? $this->time($timestamp) : null;
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return $value === null || $value === '' ? null : $value;
    }
}
