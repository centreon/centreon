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

namespace Tests\App\PlatformStatus\Domain\Service;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnection;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnectionStateEnum;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerDirectionEnum;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerEndpoint;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerModule;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerStatistics;
use App\PlatformStatus\Domain\Model\PollerPerformance\BrokerMap;
use App\PlatformStatus\Domain\Model\PollerPerformance\ConfiguredBroker;
use App\PlatformStatus\Domain\Model\PollerPerformance\ConfiguredEndpoint;
use App\PlatformStatus\Domain\Model\PollerPerformance\MapLink;
use App\PlatformStatus\Domain\Model\PollerPerformance\MapNodeKindEnum;
use App\PlatformStatus\Domain\Service\BrokerMapBuilder;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BrokerMapBuilderTest extends TestCase
{
    private const CENTRAL = 1;
    private const POLLER = 2;
    private const ADDRESSES = [self::CENTRAL => '127.0.0.1', self::POLLER => '192.0.2.2'];

    /**
     * The platform a wizard sets up: each engine sends to the broker of the central, which feeds the database and the
     * broker that writes the graphs.
     */
    public function testItFollowsTheDataFromTheEnginesToTheStorage(): void
    {
        $map = $this->build([
            $this->broker(10, self::CENTRAL, 'central-broker', [
                $this->receiveOn('from-engines', port: 5669),
                $this->sendTo('to-graphs', 'localhost', 5670),
                new ConfiguredEndpoint('database', BrokerDirectionEnum::Output, 'unified_sql'),
            ]),
            $this->broker(11, self::CENTRAL, 'central-rrd', [
                $this->receiveOn('from-broker', port: 5670),
                new ConfiguredEndpoint('graphs', BrokerDirectionEnum::Output, 'rrd'),
            ]),
            $this->broker(12, self::CENTRAL, 'central-module', [$this->sendTo('to-broker', 'localhost', 5669)], isEngineModule: true),
            $this->broker(20, self::POLLER, 'poller-module', [$this->sendTo('to-central', '203.0.113.9', 5669)], isEngineModule: true),
        ]);

        self::assertSame([
            'to-graphs: broker-10 > broker-11',
            'database: broker-10 > broker-10-2',
            'graphs: broker-11 > broker-11-1',
            'to-broker: broker-12 > broker-10',
            'to-central: broker-20 > broker-10',
        ], $this->linksOf($map));
        self::assertSame([
            'broker-10' => [MapNodeKindEnum::Broker, 'central-broker', self::CENTRAL],
            'broker-11' => [MapNodeKindEnum::Broker, 'central-rrd', self::CENTRAL],
            'broker-12' => [MapNodeKindEnum::Engine, 'central-module', self::CENTRAL],
            'broker-20' => [MapNodeKindEnum::Engine, 'poller-module', self::POLLER],
            'broker-10-2' => [MapNodeKindEnum::Database, 'database', null],
            'broker-11-1' => [MapNodeKindEnum::Graphs, 'graphs', null],
        ], $this->nodesOf($map));
    }

    public function testTheDataGoesToTheInputThatOpensTheConnection(): void
    {
        $map = $this->build([
            $this->broker(10, self::CENTRAL, 'central-broker', [$this->receiveOn('fetch', '192.0.2.2', 5669)]),
            $this->broker(20, self::POLLER, 'poller-module', [$this->sendTo('wait', port: 5669)], isEngineModule: true),
        ]);

        self::assertSame(['fetch: broker-20 > broker-10'], $this->linksOf($map));
    }

    /**
     * @return iterable<string, array{ConfiguredEndpoint, string}>
     */
    public static function provideConnections(): iterable
    {
        $output = static fn (string $host, int $port): ConfiguredEndpoint => new ConfiguredEndpoint('out', BrokerDirectionEnum::Output, 'ipv4', $host, $port);

        yield 'the poller at the address' => [$output('192.0.2.2', 5669), 'broker-20'];

        yield 'its own server' => [$output('127.0.0.1', 5669), 'broker-11'];

        yield 'a poller that does not listen to the port' => [$output('192.0.2.2', 9999), 'server-192.0.2.2:9999'];

        yield 'a port of its own server nothing listens to' => [$output('localhost', 5671), 'server-localhost:5671-1'];
    }

    #[DataProvider('provideConnections')]
    public function testItFindsWhatListensWhereItConnects(ConfiguredEndpoint $endpoint, string $target): void
    {
        $map = $this->build([
            $this->broker(10, self::CENTRAL, 'sender', [$endpoint]),
            $this->broker(11, self::CENTRAL, 'central', [$this->receiveOn('in', port: 5669)]),
            $this->broker(20, self::POLLER, 'poller', [$this->receiveOn('in', port: 5669), $this->receiveOn('in-2', port: 5671)]),
            // it sends too: nothing goes from an output to an output
            $this->broker(30, 3, 'other', [$this->sendTo('out', port: 5671)]),
        ]);

        self::assertSame(["out: broker-10 > {$target}"], $this->linksOf($map));
    }

    public function testAnAddressNoPollerHasIsTheCentralWhenItHasALocalOne(): void
    {
        $brokers = [
            $this->broker(20, self::POLLER, 'poller', [$this->sendTo('out', '203.0.113.9', 5669)]),
            // a remote server listens to the same port
            $this->broker(30, 3, 'remote', [$this->receiveOn('in', port: 5669)]),
        ];
        $central = $this->broker(10, self::CENTRAL, 'central', [$this->receiveOn('in', port: 5669)]);

        self::assertSame(['out: broker-20 > broker-10'], $this->linksOf($this->build([...$brokers, $central])));
        // a user who does not see the central
        self::assertSame(['out: broker-20 > server-203.0.113.9:5669'], $this->linksOf($this->build($brokers, centralId: null)));
        // the address of a poller the user does not see
        self::assertSame(
            ['out: broker-20 > server-203.0.113.9:5669'],
            $this->linksOf($this->build([...$brokers, $central], takenAddresses: ['203.0.113.9'])),
        );
        // the central has its own address: this one is something else
        self::assertSame(
            ['out: broker-20 > server-203.0.113.9:5669'],
            $this->linksOf($this->build([...$brokers, $central], addresses: [self::CENTRAL => '192.0.2.1', self::POLLER => '192.0.2.2'])),
        );
    }

    public function testTheCentralDoesNotSendToItselfThroughAnAddressNoPollerHas(): void
    {
        $map = $this->build([
            $this->broker(10, self::CENTRAL, 'sender', [$this->sendTo('out', '203.0.113.9', 5669)]),
            $this->broker(11, self::CENTRAL, 'other', [$this->receiveOn('in', port: 5669)]),
        ]);

        self::assertSame(['out: broker-10 > server-203.0.113.9:5669'], $this->linksOf($map));
    }

    public function testTheEventsWaitWhereTheyAreSentFrom(): void
    {
        $brokers = [
            $this->broker(10, self::CENTRAL, 'central', [$this->receiveOn('fetch', '192.0.2.2', 5669)]),
            $this->broker(20, self::POLLER, 'poller', [$this->sendTo('wait', port: 5669)], isEngineModule: true),
        ];
        $receiver = $this->statistics('fetch', BrokerConnectionStateEnum::Disconnected, 0);

        self::assertEquals(
            [new MapLink('broker-20', 'broker-10', 'fetch', BrokerConnectionStateEnum::Disconnected, 1.5, 50000, false)],
            $this->build($brokers, [10 => $receiver, 20 => $this->statistics('wait', BrokerConnectionStateEnum::Listening, 50000)])->links->toArray(),
        );
        self::assertNull($this->build($brokers, [10 => $receiver])->links->toArray()[0]->queuedEvents);
        // what sends is not on the map
        self::assertNull($this->build([$brokers[0]], [10 => $receiver])->links->toArray()[0]->queuedEvents);
    }

    public function testAnInputThatReadsAFileIsNotOnTheMap(): void
    {
        $map = $this->build([
            $this->broker(10, self::CENTRAL, 'broker', [new ConfiguredEndpoint('replay', BrokerDirectionEnum::Input, 'file')]),
        ]);

        self::assertSame([], $this->linksOf($map));
        self::assertCount(1, $map->nodes);
    }

    public function testTheStatisticsTellTheStateOfALink(): void
    {
        $links = $this->build([
            $this->broker(10, self::CENTRAL, 'broker', [
                new ConfiguredEndpoint('known', BrokerDirectionEnum::Output, 'lua', isEncrypted: true),
                new ConfiguredEndpoint('not-published', BrokerDirectionEnum::Output, 'lua'),
            ]),
        ], [10 => $this->statistics('known', BrokerConnectionStateEnum::Disconnected, 12)])->links->toArray();

        self::assertEquals([
            new MapLink('broker-10', 'broker-10-0', 'known', BrokerConnectionStateEnum::Disconnected, 1.5, 12, true),
            new MapLink('broker-10', 'broker-10-1', 'not-published', BrokerConnectionStateEnum::Unknown, null, null, false),
        ], $links);
    }

    /**
     * @param list<ConfiguredBroker> $brokers
     * @param array<int, BrokerStatistics> $statistics
     * @param array<int, string> $addresses
     * @param list<string> $takenAddresses
     */
    private function build(array $brokers, array $statistics = [], ?int $centralId = self::CENTRAL, array $addresses = self::ADDRESSES, array $takenAddresses = []): BrokerMap
    {
        return (new BrokerMapBuilder())->build(new Collection($brokers, ConfiguredBroker::class), $addresses, $centralId, $takenAddresses, $statistics);
    }

    private function statistics(string $name, BrokerConnectionStateEnum $state, int $queuedEvents): BrokerStatistics
    {
        $connection = new BrokerConnection($name, $state, 'status', 1.5, $queuedEvents, 0, null, null, null, false, null, null, [], []);

        return new BrokerStatistics(
            null,
            new \DateTimeImmutable('2026-10-05T10:00:00Z'),
            new Collection([new BrokerEndpoint($connection, null, null, null, new Collection([], BrokerConnection::class), [])], BrokerEndpoint::class),
            new Collection([], BrokerModule::class),
        );
    }

    /**
     * @param list<ConfiguredEndpoint> $endpoints
     */
    private function broker(int $id, int $pollerId, string $name, array $endpoints, bool $isEngineModule = false): ConfiguredBroker
    {
        return new ConfiguredBroker($id, new PollerId($pollerId), $name, $isEngineModule, new Collection($endpoints, ConfiguredEndpoint::class));
    }

    private function receiveOn(string $name, ?string $host = null, int $port = 5669): ConfiguredEndpoint
    {
        return new ConfiguredEndpoint($name, BrokerDirectionEnum::Input, 'ipv4', $host, $port);
    }

    private function sendTo(string $name, ?string $host = null, int $port = 5669): ConfiguredEndpoint
    {
        return new ConfiguredEndpoint($name, BrokerDirectionEnum::Output, 'ipv4', $host, $port);
    }

    /**
     * @return list<string>
     */
    private function linksOf(BrokerMap $map): array
    {
        return array_values(array_map(static fn (MapLink $link): string => "{$link->name}: {$link->source} > {$link->target}", $map->links->toArray()));
    }

    /**
     * @return array<string, array{MapNodeKindEnum, string, int|null}>
     */
    private function nodesOf(BrokerMap $map): array
    {
        $nodes = [];
        foreach ($map->nodes as $node) {
            $nodes[$node->id] = [$node->kind, $node->name, $node->pollerId?->value];
        }

        return $nodes;
    }
}
