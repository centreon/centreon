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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\State\BrokerStatistics;

use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnection;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerEndpoint;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerModule;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerStatistics;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\BrokerStatistics\BrokerConnectionOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\BrokerStatistics\BrokerEndpointOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\BrokerStatistics\BrokerModuleOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\BrokerStatistics\BrokerOutput;
use App\Shared\Infrastructure\TransformerInterface;
use Psr\Clock\ClockInterface;

/**
 * @implements TransformerInterface<PublishedBroker, BrokerOutput>
 */
final readonly class BrokerOutputTransformer implements TransformerInterface
{
    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    public function transform(mixed $from): BrokerOutput
    {
        if (! $from->statistics instanceof BrokerStatistics) {
            return new BrokerOutput(name: $from->name, failure: $from->failure);
        }

        return new BrokerOutput(
            name: $from->name,
            failure: null,
            version: $from->statistics->version,
            measuredAt: $from->statistics->measuredAt,
            isOutdated: $from->statistics->isOutdated($this->clock->now()),
            endpoints: array_values(array_map($this->endpoint(...), iterator_to_array($from->statistics->endpoints))),
            modules: array_values(array_map(
                static fn (BrokerModule $module): BrokerModuleOutput => new BrokerModuleOutput($module->name, $module->isLoaded),
                iterator_to_array($from->statistics->modules),
            )),
        );
    }

    private function endpoint(BrokerEndpoint $endpoint): BrokerEndpointOutput
    {
        return new BrokerEndpointOutput(
            direction: $endpoint->direction,
            connection: $this->connection($endpoint->connection),
            isOnePeerRetention: $endpoint->isOnePeerRetention,
            failover: $endpoint->failover instanceof BrokerConnection ? $this->connection($endpoint->failover) : null,
            clients: array_values(array_map($this->connection(...), iterator_to_array($endpoint->clients))),
            peers: $endpoint->peers,
        );
    }

    private function connection(BrokerConnection $connection): BrokerConnectionOutput
    {
        return new BrokerConnectionOutput(
            name: $connection->name,
            state: $connection->state,
            status: $connection->status,
            eventsPerSecond: round($connection->eventsPerSecond, 2),
            queuedEvents: $connection->queuedEvents,
            unacknowledgedEvents: $connection->unacknowledgedEvents,
            lastEventAt: $connection->lastEventAt,
            lastConnectionAttemptAt: $connection->lastConnectionAttemptAt,
            lastConnectionSuccessAt: $connection->lastConnectionSuccessAt,
            hasQueueFile: $connection->hasQueueFile,
            queueFile: $connection->queueFile,
            memoryFile: $connection->memoryFile,
            readFilters: $connection->readFilters,
            writeFilters: $connection->writeFilters,
        );
    }
}
