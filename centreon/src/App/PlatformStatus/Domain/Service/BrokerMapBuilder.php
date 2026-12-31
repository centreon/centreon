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

namespace App\PlatformStatus\Domain\Service;

use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnection;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnectionStateEnum;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerDirectionEnum;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerStatistics;
use App\PlatformStatus\Domain\Model\PollerPerformance\BrokerMap;
use App\PlatformStatus\Domain\Model\PollerPerformance\ConfiguredBroker;
use App\PlatformStatus\Domain\Model\PollerPerformance\ConfiguredEndpoint;
use App\PlatformStatus\Domain\Model\PollerPerformance\MapLink;
use App\PlatformStatus\Domain\Model\PollerPerformance\MapNode;
use App\PlatformStatus\Domain\Model\PollerPerformance\MapNodeKindEnum;
use App\Shared\Domain\Collection;

/**
 * Draws where the data goes, from the configuration of the brokers: the output of one leads to the input of another
 * when one connects to the port the other listens to. The statistics tell the state of each link.
 */
final readonly class BrokerMapBuilder
{
    /**
     * @param Collection<ConfiguredBroker> $brokers
     * @param array<int, string> $addresses of the pollers, by id
     * @param int|null $centralId null when it is not one of these pollers
     * @param list<string> $takenAddresses of all the pollers, those the user does not see included
     * @param array<int, BrokerStatistics> $statistics by id of broker, those that tell what it does now
     */
    public function build(Collection $brokers, array $addresses, ?int $centralId, array $takenAddresses, array $statistics): BrokerMap
    {
        $nodes = [];
        $links = [];
        // the central is installed with a local address: the others connect to one that no poller has
        $unlocatedCentralId = $centralId !== null && ConfiguredEndpoint::isLocal($addresses[$centralId] ?? '') ? $centralId : null;

        foreach ($brokers as $broker) {
            $id = $this->idOf($broker);
            $nodes[$id] = new MapNode(
                $id,
                $broker->isEngineModule ? MapNodeKindEnum::Engine : MapNodeKindEnum::Broker,
                $broker->name,
                $broker->pollerId,
                $broker->id,
            );
        }

        foreach ($brokers as $broker) {
            foreach ($broker->endpoints as $index => $endpoint) {
                // it is on the map through those that connect to it
                if ($endpoint->isListening()) {
                    continue;
                }
                // an input reads from the network only: a file it reads is no part of the platform
                if (! $endpoint->isOnNetwork() && $endpoint->direction === BrokerDirectionEnum::Input) {
                    continue;
                }

                $isOutput = $endpoint->direction === BrokerDirectionEnum::Output;
                $connection = $this->findConnection($statistics[$broker->id] ?? null, $endpoint->name);
                // the events wait where they are sent from
                $queuedEvents = $isOutput ? $connection?->queuedEvents : null;

                $peer = $endpoint->isOnNetwork() ? $this->findPeer($broker, $endpoint, $brokers, $addresses, $unlocatedCentralId, $takenAddresses) : null;
                if ($peer !== null) {
                    [$otherBroker, $otherEndpoint] = $peer;
                    $otherId = $this->idOf($otherBroker);
                    if (! $isOutput) {
                        $queuedEvents = $this->findConnection($statistics[$otherBroker->id] ?? null, $otherEndpoint->name)?->queuedEvents;
                    }
                } else {
                    $other = $this->outside($broker, $endpoint, $index);
                    $otherId = $other->id;
                    $nodes[$otherId] ??= $other;
                }

                $links[] = new MapLink(
                    source: $isOutput ? $this->idOf($broker) : $otherId,
                    target: $isOutput ? $otherId : $this->idOf($broker),
                    name: $endpoint->name,
                    state: $connection->state ?? BrokerConnectionStateEnum::Unknown,
                    eventsPerSecond: $connection?->eventsPerSecond,
                    queuedEvents: $queuedEvents,
                    isEncrypted: $endpoint->isEncrypted,
                );
            }
        }

        return new BrokerMap(new Collection(array_values($nodes), MapNode::class), new Collection($links, MapLink::class));
    }

    /**
     * What listens where the endpoint connects, null when it is none of the brokers.
     *
     * @param Collection<ConfiguredBroker> $brokers
     * @param array<int, string> $addresses
     * @param int|null $centralId when its address is not known
     * @param list<string> $takenAddresses
     *
     * @return array{ConfiguredBroker, ConfiguredEndpoint}|null
     */
    private function findPeer(ConfiguredBroker $from, ConfiguredEndpoint $endpoint, Collection $brokers, array $addresses, ?int $centralId, array $takenAddresses): ?array
    {
        $pollerIds = $endpoint->connectsToItsOwnServer()
            ? [$from->pollerId->value]
            : array_keys($addresses, $endpoint->host, true);
        if ($pollerIds === [] && $centralId !== null && $centralId !== $from->pollerId->value && ! \in_array($endpoint->host, $takenAddresses, true)) {
            $pollerIds = [$centralId];
        }

        foreach ($brokers as $broker) {
            if ($broker->id === $from->id) {
                continue;
            }
            if (! \in_array($broker->pollerId->value, $pollerIds, true)) {
                continue;
            }
            foreach ($broker->endpoints as $candidate) {
                if ($candidate->isListening() && $candidate->port === $endpoint->port && $candidate->direction !== $endpoint->direction) {
                    return [$broker, $candidate];
                }
            }
        }

        return null;
    }

    /**
     * What the endpoint reaches that is no broker.
     */
    private function outside(ConfiguredBroker $broker, ConfiguredEndpoint $endpoint, int $index): MapNode
    {
        if (! $endpoint->isOnNetwork()) {
            return new MapNode("{$this->idOf($broker)}-{$index}", MapNodeKindEnum::ofEndpointType($endpoint->type), $endpoint->name);
        }
        $address = "{$endpoint->host}:{$endpoint->port}";

        return new MapNode(
            // `localhost` is not the same server for all
            "server-{$address}" . ($endpoint->connectsToItsOwnServer() ? "-{$broker->pollerId->value}" : ''),
            MapNodeKindEnum::Server,
            $address,
        );
    }

    private function findConnection(?BrokerStatistics $statistics, string $name): ?BrokerConnection
    {
        foreach ($statistics->endpoints ?? [] as $endpoint) {
            if ($endpoint->connection->name === $name) {
                return $endpoint->connection;
            }
        }

        return null;
    }

    private function idOf(ConfiguredBroker $broker): string
    {
        return "broker-{$broker->id}";
    }
}
