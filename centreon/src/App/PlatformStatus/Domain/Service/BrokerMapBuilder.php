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
     * @param array<int, BrokerStatistics> $statistics by id of broker, those that tell what it does now
     */
    public function build(Collection $brokers, array $addresses, array $statistics): BrokerMap
    {
        $nodes = [];
        $links = [];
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

                $other = $endpoint->isOnNetwork()
                    ? $this->findPeer($broker, $endpoint, $brokers, $addresses)
                    : new MapNode("{$this->idOf($broker)}-{$index}", MapNodeKindEnum::ofEndpointType($endpoint->type), $endpoint->name);
                $nodes[$other->id] ??= $other;

                $isOutput = $endpoint->direction === BrokerDirectionEnum::Output;
                $connection = $this->findConnection($statistics[$broker->id] ?? null, $endpoint->name);
                $links[] = new MapLink(
                    source: $isOutput ? $this->idOf($broker) : $other->id,
                    target: $isOutput ? $other->id : $this->idOf($broker),
                    name: $endpoint->name,
                    state: $connection->state ?? BrokerConnectionStateEnum::Unknown,
                    eventsPerSecond: $connection?->eventsPerSecond,
                    queuedEvents: $connection?->queuedEvents,
                    isEncrypted: $endpoint->isEncrypted,
                );
            }
        }

        return new BrokerMap(new Collection(array_values($nodes), MapNode::class), new Collection($links, MapLink::class));
    }

    /**
     * What listens where the endpoint connects.
     *
     * @param Collection<ConfiguredBroker> $brokers
     * @param array<int, string> $addresses
     */
    private function findPeer(ConfiguredBroker $from, ConfiguredEndpoint $endpoint, Collection $brokers, array $addresses): MapNode
    {
        $listeningBrokers = array_values(array_filter(
            $brokers->toArray(),
            fn (ConfiguredBroker $broker): bool => $broker->id !== $from->id && $this->listensFor($broker, $endpoint),
        ));
        $isOnTheSameServer = static fn (ConfiguredBroker $broker): bool => $broker->pollerId->value === $from->pollerId->value;

        if ($endpoint->connectsToItsOwnServer()) {
            $peers = array_filter($listeningBrokers, $isOnTheSameServer);
        } else {
            $pollersAtTheAddress = array_keys($addresses, $endpoint->host, true);
            $peers = array_filter(
                $listeningBrokers,
                static fn (ConfiguredBroker $broker): bool => \in_array($broker->pollerId->value, $pollersAtTheAddress, true),
            );
            // the central server often has a local address: the only one that listens to the port must be the one
            if ($peers === [] && $pollersAtTheAddress === []) {
                $others = array_filter($listeningBrokers, static fn (ConfiguredBroker $broker): bool => ! $isOnTheSameServer($broker));
                $peers = \count($others) === 1 ? $others : [];
            }
        }

        $peer = array_values($peers)[0] ?? null;

        return $peer instanceof ConfiguredBroker
            ? new MapNode($this->idOf($peer), MapNodeKindEnum::Broker, $peer->name, $peer->pollerId, $peer->id)
            : new MapNode(
                // `localhost` is not the same server for all
                "server-{$endpoint->host}:{$endpoint->port}" . ($endpoint->connectsToItsOwnServer() ? "-{$from->pollerId->value}" : ''),
                MapNodeKindEnum::Server,
                "{$endpoint->host}:{$endpoint->port}",
            );
    }

    private function listensFor(ConfiguredBroker $broker, ConfiguredEndpoint $endpoint): bool
    {
        foreach ($broker->endpoints as $candidate) {
            if ($candidate->isListening() && $candidate->port === $endpoint->port && $candidate->direction !== $endpoint->direction) {
                return true;
            }
        }

        return false;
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
