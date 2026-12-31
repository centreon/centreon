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

namespace Tests\App\PlatformStatus\Infrastructure\File;

use App\PlatformStatus\Domain\Exception\BrokerStatisticsUnavailableException;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnection;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnectionStateEnum;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerDirectionEnum;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerEndpoint;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerModule;
use App\PlatformStatus\Domain\Model\BrokerStatistics\StatisticsFailureEnum;
use App\PlatformStatus\Infrastructure\File\BrokerStatisticsDecoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BrokerStatisticsDecoderTest extends TestCase
{
    private const NOW = 1798105072;

    public function testItReadsTheGeneralInformationAndTheModules(): void
    {
        $statistics = (new BrokerStatisticsDecoder())->decode($this->json([
            'version' => '26.10.1',
            'module/usr/share/centreon/lib/centreon-broker/10-neb.so' => ['state' => 'loaded'],
            'module/usr/share/centreon/lib/centreon-broker/80-event_script.so' => ['state' => 'unloaded'],
            'mysql manager' => ['delay since last check' => '0'],
        ]), []);

        self::assertSame('26.10.1', $statistics->version);
        self::assertSame(self::NOW, $statistics->measuredAt->getTimestamp());
        self::assertCount(0, $statistics->endpoints);
        self::assertSame(
            [['neb', true], ['event_script', false]],
            array_map(static fn (BrokerModule $module): array => [$module->name, $module->isLoaded], iterator_to_array($statistics->modules)),
        );
    }

    public function testItReadsAnEndpointThatSendsEvents(): void
    {
        $endpoint = $this->decodeEndpoint('rrd-output', [
            'state' => 'connected',
            'status' => 'reading event from multiplexing engine',
            'event_processing_speed' => 5.8,
            'queued_events' => 36,
            'unacknowledged_events' => 12,
            'bbdo_unacknowledged_events' => 0.0,
            'last_event_at' => 1798105070.0,
            'last_connection_attempt' => 1797690109.0,
            'last_connection_success' => -1.0,
            'queue_file_enabled' => true,
            'queue_file_path' => '/var/lib/centreon-broker//master.queue.rrd',
            'memory_file_path' => '/var/lib/centreon-broker//master.memory.rrd',
            'read_filters' => 'all',
            'write_filters' => 'remove_graphs, remove_graphs, Host',
            'failover' => null,
        ], ['rrd-output' => BrokerDirectionEnum::Output]);

        self::assertSame(BrokerDirectionEnum::Output, $endpoint->direction);
        self::assertNull($endpoint->isOnePeerRetention);
        self::assertNull($endpoint->failover);
        self::assertCount(0, $endpoint->clients);
        self::assertSame([], $endpoint->peers);

        $connection = $endpoint->connection;
        self::assertSame('rrd-output', $connection->name);
        self::assertSame(BrokerConnectionStateEnum::Connected, $connection->state);
        self::assertSame('reading event from multiplexing engine', $connection->status);
        self::assertSame(5.8, $connection->eventsPerSecond);
        self::assertSame(36, $connection->queuedEvents);
        self::assertSame(12, $connection->unacknowledgedEvents);
        self::assertSame(1798105070, $connection->lastEventAt?->getTimestamp());
        self::assertSame(1797690109, $connection->lastConnectionAttemptAt?->getTimestamp());
        self::assertNull($connection->lastConnectionSuccessAt);
        self::assertSame('/var/lib/centreon-broker/master.queue.rrd', $connection->queueFile);
        self::assertSame('/var/lib/centreon-broker/master.memory.rrd', $connection->memoryFile);
        self::assertSame(['all'], $connection->readFilters);
        self::assertSame(['remove_graphs', 'Host'], $connection->writeFilters);
    }

    /**
     * The connections are numbered by the broker, not from 1: none of them may be forgotten.
     */
    public function testItReadsEveryConnectionOfAnEndpointThatListens(): void
    {
        $endpoint = $this->decodeEndpoint('master-input', [
            'state' => 'listening',
            'one_peer_retention_mode' => false,
            'peers' => '2: 192.0.2.10:38734, 192.0.2.11:53341',
            'master-input-365' => ['state' => 'connected', 'bbdo_unacknowledged_events' => 36.0],
            'master-input-1' => ['state' => 'connected'],
        ]);

        self::assertNull($endpoint->direction);
        self::assertFalse($endpoint->isOnePeerRetention);
        self::assertSame(['192.0.2.10:38734', '192.0.2.11:53341'], $endpoint->peers);
        self::assertSame(
            [['master-input-1', 0], ['master-input-365', 36]],
            array_map(
                static fn (BrokerConnection $client): array => [$client->name, $client->unacknowledgedEvents],
                iterator_to_array($endpoint->clients),
            ),
        );
    }

    public function testANameMayEndWithAParenthesis(): void
    {
        $endpoint = $this->decodeEndpoint('sql (main)', ['peers' => '1: 192.0.2.10:38734', 'sql (main)-3' => []], ['sql (main)' => BrokerDirectionEnum::Input]);

        self::assertSame('sql (main)', $endpoint->connection->name);
        self::assertSame(BrokerDirectionEnum::Input, $endpoint->direction);
        self::assertCount(1, $endpoint->clients);
    }

    public function testItReadsThatAPeerWaitsInAFileItDoesNotName(): void
    {
        $endpoint = $this->decodeEndpoint('master-input', ['master-input-1' => ['queue_file_enabled' => true]]);
        $client = iterator_to_array($endpoint->clients)[0];

        self::assertTrue($client->hasQueueFile);
        self::assertNull($client->queueFile);
        self::assertFalse($endpoint->connection->hasQueueFile);
    }

    public function testItReadsNoPeerFromAnEndpointNobodyJoined(): void
    {
        self::assertSame([], $this->decodeEndpoint('master-input', ['state' => 'listening', 'peers' => '0: '])->peers);
    }

    public function testItReadsTheFailover(): void
    {
        $endpoint = $this->decodeEndpoint('sql', ['state' => 'connecting', 'failover' => ['state' => 'connected', 'queued_events' => 4]]);

        self::assertSame(BrokerConnectionStateEnum::Connected, $endpoint->failover?->state);
        self::assertSame(4, $endpoint->failover->queuedEvents);
    }

    /**
     * An older poller names some properties with spaces, and answers "yes" or "no".
     */
    public function testItReadsTheNamesOfAnOlderBroker(): void
    {
        $statistics = (new BrokerStatisticsDecoder())->decode($this->json([
            'endpoint (sql)' => ['state' => 'blocked', 'queue file enabled' => 'yes', 'queue file' => '/q', 'memory file' => '/m', 'one_peer_retention_mode' => 'yes'],
        ]), []);
        $endpoint = iterator_to_array($statistics->endpoints)[0];

        self::assertSame('sql', $endpoint->connection->name);
        self::assertSame(BrokerConnectionStateEnum::Blocked, $endpoint->connection->state);
        self::assertSame('/q', $endpoint->connection->queueFile);
        self::assertSame('/m', $endpoint->connection->memoryFile);
        self::assertTrue($endpoint->isOnePeerRetention);
    }

    public function testMissingOrUnexpectedValuesDoNotPreventTheRestFromBeingRead(): void
    {
        $connection = $this->decodeEndpoint('sql', [
            'state' => 'dreaming',
            'event_processing_speed' => 'fast',
            'queued_events' => -5,
            'queue_file_enabled' => false,
            'queue_file_path' => '/q',
        ])->connection;

        self::assertSame(BrokerConnectionStateEnum::Unknown, $connection->state);
        self::assertSame('', $connection->status);
        self::assertSame(0.0, $connection->eventsPerSecond);
        self::assertSame(0, $connection->queuedEvents);
        self::assertNull($connection->lastEventAt);
        self::assertFalse($connection->hasQueueFile);
        self::assertNull($connection->queueFile);
        self::assertSame([], $connection->readFilters);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideWhatABrokerDoesNotPublish(): iterable
    {
        yield 'nothing' => [''];

        yield 'a content cut short' => ['{"now": 1798105072, "endpoint sql": {'];

        yield 'something else than an object' => ['12'];

        yield 'no date' => ['{"version": "26.10.1"}'];
    }

    #[DataProvider('provideWhatABrokerDoesNotPublish')]
    public function testItRefusesWhatABrokerDoesNotPublish(string $json): void
    {
        try {
            (new BrokerStatisticsDecoder())->decode($json, []);
        } catch (BrokerStatisticsUnavailableException $exception) {
            self::assertSame(StatisticsFailureEnum::Unreadable, $exception->failure);

            return;
        }

        self::fail('The content was read.');
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, BrokerDirectionEnum> $directions
     */
    private function decodeEndpoint(string $name, array $values, array $directions = []): BrokerEndpoint
    {
        $statistics = (new BrokerStatisticsDecoder())->decode($this->json(["endpoint {$name}" => ['name' => $name, ...$values]]), $directions);
        self::assertCount(1, $statistics->endpoints);

        return iterator_to_array($statistics->endpoints)[0];
    }

    /**
     * @param array<string, mixed> $content
     */
    private function json(array $content): string
    {
        return json_encode(['now' => self::NOW, ...$content], \JSON_THROW_ON_ERROR);
    }
}
