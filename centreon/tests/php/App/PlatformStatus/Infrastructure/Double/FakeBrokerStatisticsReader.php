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

namespace Tests\App\PlatformStatus\Infrastructure\Double;

use App\PlatformStatus\Domain\Exception\BrokerStatisticsUnavailableException;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnection;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnectionStateEnum;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerEndpoint;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerModule;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerStatistics;
use App\PlatformStatus\Domain\Model\BrokerStatistics\MonitoredBroker;
use App\PlatformStatus\Domain\Model\BrokerStatistics\StatisticsFailureEnum;
use App\PlatformStatus\Domain\Service\BrokerStatisticsReaderInterface;
use App\Shared\Domain\Collection;

/**
 * Publishes one endpoint per input or output of the broker, or fails for a broker whose name says so.
 */
final readonly class FakeBrokerStatisticsReader implements BrokerStatisticsReaderInterface
{
    public function __construct(private string $measuredAt = '2026-10-05T10:00:00+00:00')
    {
    }

    public function read(MonitoredBroker $broker): BrokerStatistics
    {
        if (str_starts_with($broker->name, 'stopped')) {
            throw new BrokerStatisticsUnavailableException(StatisticsFailureEnum::NotPublished);
        }

        $endpoints = [];
        foreach ($broker->directions as $name => $direction) {
            $connection = $this->connection((string) $name);
            $endpoints[] = new BrokerEndpoint(
                $connection,
                $direction,
                false,
                $this->connection("{$name}-failover"),
                new Collection([$this->connection("{$name}-12")], BrokerConnection::class),
                ['192.0.2.10:38734'],
            );
        }

        return new BrokerStatistics(
            '26.10.1',
            new \DateTimeImmutable($this->measuredAt),
            new Collection($endpoints, BrokerEndpoint::class),
            new Collection([new BrokerModule('neb', true)], BrokerModule::class),
        );
    }

    private function connection(string $name): BrokerConnection
    {
        $date = static fn (string $time): \DateTimeImmutable => new \DateTimeImmutable("2026-10-05T{$time}+00:00");

        return new BrokerConnection(
            name: $name,
            state: BrokerConnectionStateEnum::Connected,
            status: 'busy',
            eventsPerSecond: 5.804,
            queuedEvents: 36,
            unacknowledgedEvents: 12,
            lastEventAt: $date('09:59:03'),
            lastConnectionAttemptAt: $date('09:59:01'),
            lastConnectionSuccessAt: $date('09:59:02'),
            hasQueueFile: true,
            queueFile: '/queue',
            memoryFile: '/memory',
            readFilters: ['all'],
            writeFilters: ['Host'],
        );
    }
}
