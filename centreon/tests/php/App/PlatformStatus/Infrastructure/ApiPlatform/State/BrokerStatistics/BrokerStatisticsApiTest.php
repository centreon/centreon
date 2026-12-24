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

namespace Tests\App\PlatformStatus\Infrastructure\ApiPlatform\State\BrokerStatistics;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\PlatformStatus\Domain\Exception\BrokerStatisticsUnavailableException;
use App\PlatformStatus\Domain\Model\BrokerStatistics\MonitoredBroker;
use App\PlatformStatus\Domain\Service\BrokerStatisticsReaderInterface;
use App\PlatformStatus\Infrastructure\File\FileBrokerStatisticsReader;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\PlatformStatus\Infrastructure\ApiPlatform\GrantsBrokerStatisticsTopologyRole;
use Tests\App\PlatformStatus\Infrastructure\Double\FakeBrokerStatisticsReader;
use Tests\App\Shared\ApiTestCase;

final class BrokerStatisticsApiTest extends ApiTestCase
{
    use GrantsBrokerStatisticsTopologyRole;
    private const ENDPOINT = '/api/administration/broker_statistics';

    private Connection $connection;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        self::getContainer()->set(BrokerStatisticsReaderInterface::class, new FakeBrokerStatisticsReader());
        // nagios_server.name is a short column
        $this->tag = bin2hex(random_bytes(4));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideOperations(): iterable
    {
        yield 'statistics' => ['/1'];

        yield 'pollers' => ['/pollers'];
    }

    public function testThePlatformReadsWhatItsBrokersPublish(): void
    {
        self::ensureKernelShutdown();
        $reader = self::getContainer()->get(BrokerStatisticsReaderInterface::class);
        self::assertInstanceOf(FileBrokerStatisticsReader::class, $reader);

        $this->expectException(BrokerStatisticsUnavailableException::class);
        $reader->read(new MonitoredBroker(new PollerId(99999999), 'missing', '/var/lib/centreon-broker', isLocal: false));
    }

    #[DataProvider('provideOperations')]
    public function testItRequiresAuthentication(string $path): void
    {
        $this->request('GET', self::ENDPOINT . $path);

        self::assertResponseStatusCodeSame(401);
    }

    #[DataProvider('provideOperations')]
    public function testItIsForbiddenWithoutTheMenuAccess(string $path): void
    {
        $this->createApiUser($this->connection, "nobody-{$this->tag}");
        $this->login("nobody-{$this->tag}");

        $this->request('GET', self::ENDPOINT . $path);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItGivesTheStatisticsOfEachBrokerOfThePoller(): void
    {
        $pollerId = $this->insertPoller('central', isCentral: true);
        // the daemons come first, whatever the order they were created in
        $this->insertBroker($pollerId, 'stopped', isDaemon: false);
        $brokerId = $this->insertBroker($pollerId, 'master', isDaemon: true);
        $this->insertEndpoint($brokerId, 'output', 'rrd');
        $this->insertBroker($pollerId, 'silent', publishes: false);
        $this->insertBroker($pollerId, 'disabled', isActive: false);
        $this->insertBroker($this->insertPoller('other'), 'of-another-poller');
        $this->setCollection(true);
        $this->login();

        $body = $this->request('GET', self::ENDPOINT . "/{$pollerId}")->toArray();

        self::assertResponseIsSuccessful();
        $connection = static fn (string $name): array => [
            'name' => $name,
            'state' => 'connected',
            'status' => 'busy',
            'events_per_second' => 5.8,
            'queued_events' => 36,
            'unacknowledged_events' => 12,
            'last_event_at' => '2026-10-05T09:59:03+00:00',
            'last_connection_attempt_at' => '2026-10-05T09:59:01+00:00',
            'last_connection_success_at' => '2026-10-05T09:59:02+00:00',
            'has_queue_file' => true,
            'queue_file' => '/queue',
            'memory_file' => '/memory',
            'read_filters' => ['all'],
            'write_filters' => ['Host'],
        ];
        // the API leaves the null values out
        self::assertSame([
            'poller_id' => $pollerId,
            'poller_name' => "central-{$this->tag}",
            'is_local' => true,
            'is_collection_enabled' => true,
            'brokers' => [
                [
                    'name' => 'master',
                    'version' => '26.10.1',
                    'measured_at' => '2026-10-05T10:00:00+00:00',
                    'is_outdated' => true,
                    'endpoints' => [
                        [
                            'direction' => 'output',
                            'connection' => $connection('rrd'),
                            'is_one_peer_retention' => false,
                            'failover' => $connection('rrd-failover'),
                            'clients' => [$connection('rrd-12')],
                            'peers' => ['192.0.2.10:38734'],
                        ],
                    ],
                    'modules' => [['name' => 'neb', 'is_loaded' => true]],
                ],
                ['name' => 'stopped', 'failure' => 'not_published', 'is_outdated' => false, 'endpoints' => [], 'modules' => []],
            ],
        ], $this->withoutLinkedData($body));
    }

    public function testItTellsThatTheStatisticsOfThePollersAreNotBroughtBack(): void
    {
        $pollerId = $this->insertPoller('poller');
        $this->setCollection(false);
        $this->login();

        $body = $this->request('GET', self::ENDPOINT . "/{$pollerId}")->toArray();

        self::assertFalse($body['is_local']);
        self::assertFalse($body['is_collection_enabled']);
        self::assertSame([], $body['brokers']);
    }

    public function testAPollerThatDoesNotExistOrIsDisabledIsNotFound(): void
    {
        $this->login();

        $this->request('GET', self::ENDPOINT . '/99999999');
        self::assertResponseStatusCodeSame(404);

        $this->request('GET', self::ENDPOINT . '/' . $this->insertPoller('disabled', isActive: false));
        self::assertResponseStatusCodeSame(404);
    }

    public function testAUserOnlySeesThePollersOfTheirAccessRights(): void
    {
        $visible = $this->insertPoller('visible', isCentral: true);
        $hidden = $this->insertPoller('hidden');
        $contactId = $this->loginAsBrokerStatisticsReader($this->connection, "reader-{$this->tag}");
        $this->restrictToPoller($contactId, $visible);

        $pollers = $this->request('GET', self::ENDPOINT . '/pollers')->toArray()['member'];
        self::assertIsArray($pollers);
        self::assertSame(
            [['id' => $visible, 'name' => "visible-{$this->tag}", 'is_local' => true]],
            $this->withoutLinkedData($pollers),
        );

        $this->request('GET', self::ENDPOINT . "/{$visible}");
        self::assertResponseIsSuccessful();

        $this->request('GET', self::ENDPOINT . "/{$hidden}");
        self::assertResponseStatusCodeSame(404);
    }

    public function testThePollersAreActiveOnesFilteredByNameAndPaginated(): void
    {
        $this->insertPoller('a');
        $this->insertPoller('b');
        $this->insertPoller('c', isActive: false);
        $this->login();

        $body = $this->request('GET', self::ENDPOINT . '/pollers', [
            'query' => ['name' => ['lk' => "-{$this->tag}"], 'page' => '2', 'itemsPerPage' => '1'],
        ])->toArray();

        self::assertSame(2, $body['totalItems']);
        self::assertSame(["b-{$this->tag}"], array_column((array) $body['member'], 'name'));
    }

    private function insertPoller(string $name, bool $isCentral = false, bool $isActive = true): int
    {
        $this->connection->insert('nagios_server', [
            'name' => "{$name}-{$this->tag}",
            'localhost' => $isCentral ? '1' : '0',
            'ns_activate' => $isActive ? '1' : '0',
            'is_default' => '0',
            'ns_ip_address' => '192.0.2.1',
            'uid' => random_int(300_000_000_000_000, 399_999_999_999_999),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertBroker(int $pollerId, string $name, bool $isDaemon = true, bool $isActive = true, bool $publishes = true): int
    {
        $this->connection->insert('cfg_centreonbroker', [
            'config_name' => $name,
            'config_filename' => "{$name}.json",
            'config_activate' => $isActive ? '1' : '0',
            'stats_activate' => $publishes ? '1' : '0',
            'ns_nagios_server' => $pollerId,
            'cache_directory' => '/var/lib/centreon-broker/',
            'daemon' => (int) $isDaemon,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertEndpoint(int $brokerId, string $group, string $name): void
    {
        $this->connection->insert('cfg_centreonbroker_info', [
            'config_id' => $brokerId,
            'config_key' => 'name',
            'config_value' => $name,
            'config_group' => $group,
            'config_group_id' => 0,
        ]);
    }

    private function setCollection(bool $isEnabled): void
    {
        $this->connection->delete('options', ['`key`' => 'enable_broker_stats']);
        $this->connection->insert('options', ['`key`' => 'enable_broker_stats', '`value`' => $isEnabled ? '1' : '0']);
    }

    private function restrictToPoller(int $contactId, int $pollerId): void
    {
        $this->connection->insert('acl_resources', ['acl_res_name' => "scope-{$this->tag}", 'acl_res_alias' => "scope-{$this->tag}", 'acl_res_activate' => '1']);
        $resourceId = (int) $this->connection->lastInsertId();
        $groupId = $this->connection->fetchOne('SELECT acl_group_id FROM acl_group_contacts_relations WHERE contact_contact_id = ?', [$contactId]);
        self::assertIsNumeric($groupId);
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $resourceId, 'acl_group_id' => (int) $groupId]);
        $this->connection->insert('acl_resources_poller_relations', ['acl_res_id' => $resourceId, 'poller_id' => $pollerId]);
    }

    /**
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    private function withoutLinkedData(array $value): array
    {
        $kept = [];
        foreach ($value as $key => $item) {
            if (! str_starts_with((string) $key, '@')) {
                $kept[$key] = \is_array($item) ? $this->withoutLinkedData($item) : $item;
            }
        }

        return $kept;
    }
}
