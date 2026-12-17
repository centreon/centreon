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

namespace Tests\App\Monitoring\Infrastructure\Double;

use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeId;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;

/**
 * Builds downtimes for tests: by default a fixed host downtime of web-01, held by poller 1, scheduled from
 * 1700003600 to 1700007200 and not started.
 */
final class TestDowntimes
{
    public const START = 1_700_003_600;
    public const END = 1_700_007_200;

    /**
     * @param array{
     *   id?: int,
     *   internalId?: int|null,
     *   resource?: MonitoredResource,
     *   pollerId?: int|null,
     *   author?: string|null,
     *   comment?: string|null,
     *   entry?: int|null,
     *   start?: int|null,
     *   end?: int|null,
     *   actualStart?: int|null,
     *   actualEnd?: int|null,
     *   deletion?: int|null,
     *   duration?: int,
     *   fixed?: bool,
     *   started?: bool,
     *   cancelled?: bool,
     * } $with
     */
    public static function downtime(array $with = []): Downtime
    {
        $time = static fn (?int $timestamp): ?\DateTimeImmutable => $timestamp === null ? null : new \DateTimeImmutable('@' . $timestamp);

        return new Downtime(
            id: new DowntimeId($with['id'] ?? 5),
            internalId: array_key_exists('internalId', $with) ? $with['internalId'] : 81,
            resource: $with['resource'] ?? new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1),
            pollerId: array_key_exists('pollerId', $with) ? $with['pollerId'] : 1,
            author: array_key_exists('author', $with) ? $with['author'] : 'admin',
            comment: array_key_exists('comment', $with) ? $with['comment'] : 'Disk replacement',
            entryTime: $time(array_key_exists('entry', $with) ? $with['entry'] : 1_700_000_000),
            startTime: $time(array_key_exists('start', $with) ? $with['start'] : self::START),
            endTime: $time(array_key_exists('end', $with) ? $with['end'] : self::END),
            actualStartTime: $time($with['actualStart'] ?? null),
            actualEndTime: $time($with['actualEnd'] ?? null),
            deletionTime: $time($with['deletion'] ?? null),
            duration: $with['duration'] ?? 3600,
            fixed: $with['fixed'] ?? true,
            started: $with['started'] ?? false,
            cancelled: $with['cancelled'] ?? false,
        );
    }

    public static function service(): MonitoredResource
    {
        return new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', pollerId: 1);
    }
}
