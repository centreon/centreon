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

namespace Tests\App\PlatformStatus\Infrastructure\ApiPlatform\State\PollerPerformance;

use App\PlatformStatus\Domain\Service\BrokerStatisticsReaderInterface;
use Doctrine\DBAL\Connection;
use Tests\App\PlatformStatus\Infrastructure\ApiPlatform\GrantsPlatformStatusTopologyRole;
use Tests\App\PlatformStatus\Infrastructure\Double\FakeBrokerStatisticsReader;
use Tests\App\Shared\ApiTestCase;

final class PollerPerformanceApiTest extends ApiTestCase
{
    use GrantsPlatformStatusTopologyRole;
    private const ENDPOINT = '/api/administration/poller_performance';
    private const PAGE = 50504;

    private Connection $connection;

    private Connection $realtimeConnection;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        /** @var Connection $realtimeConnection */
        $realtimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realtimeConnection = $realtimeConnection;
        // nagios_server.name is a short column
        $this->tag = bin2hex(random_bytes(4));
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutTheMenuAccess(): void
    {
        $this->createApiUser($this->connection, "nobody-{$this->tag}");
        $this->login("nobody-{$this->tag}");

        $this->request('GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheMenuAccessGivesTheStatisticsThePageShowsToo(): void
    {
        $this->publishStatisticsOf('now');
        $pollerId = $this->insertPoller('central', 1);
        $this->restrictToPoller($this->loginWithAccessTo(self::PAGE, $this->connection, "reader-{$this->tag}"), $pollerId);

        foreach ([self::ENDPOINT, "/api/administration/broker_statistics/{$pollerId}", '/api/administration/engine_statistics/pollers'] as $url) {
            $this->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
    }

    public function testItGivesTheActivityOfThePollersAndTheMapOfTheirBrokers(): void
    {
        $this->publishStatisticsOf('now');
        $uid = random_int(300_000_000_000_000, 399_999_999_999_999);
        $central = $this->insertPoller('central', $uid);
        $legacy = $this->insertPoller('legacy', $uid + 1);
        $silent = $this->insertPoller('silent', $uid + 2);
        $this->insertPoller('disabled', $uid + 3, isActive: false);
        $this->insertInstance($uid, running: 1);
        // the statistics gorgone stores are those of the id
        $this->insertAverage($central, 'Service Check Latency', '0.25');
        $this->insertAverage($central, 'Host Check Execution Time ', '1.5');
        // before it had a uid, then again since it was upgraded back
        $this->insertInstance($uid + 1, running: 1, lastAlive: 1791000000);
        $this->insertInstance($legacy, running: 1, isOutdated: true);

        $broker = $this->insertBroker($central, 'master', isDaemon: true);
        $this->insertEndpoint($broker, 'input', 0, ['name' => 'in', 'type' => 'ipv4', 'port' => '5669', 'host' => '']);
        $this->insertEndpoint($broker, 'output', 0, ['name' => 'sql', 'type' => 'unified_sql', 'db_password' => 'example']);
        $this->insertEndpoint($broker, 'logger', 0, ['name' => 'log', 'type' => 'file']);
        $module = $this->insertBroker($legacy, 'stopped-module', isDaemon: false);
        $this->insertEndpoint($module, 'output', 0, ['name' => 'to-central', 'type' => 'bbdo_client', 'port' => '5669', 'host' => '203.0.113.9', 'encryption' => 'yes']);
        $this->insertBroker($silent, 'disabled', isDaemon: true, isActive: false);
        $this->loginWithPollers($central, $legacy, $silent);

        $body = $this->withoutLinkedData($this->request('GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        $live = ['version' => '26.10.1', 'started_at' => '2026-10-05T09:00:00+00:00', 'last_alive_at' => '2026-10-05T10:00:00+00:00'];
        // the API leaves the null values out
        self::assertSame([
            ['id' => $central, 'name' => "central-{$this->tag}", 'is_local' => false, 'state' => 'running', ...$live, 'service_check_latency' => 0.25, 'host_check_execution_time' => 1.5],
            ['id' => $legacy, 'name' => "legacy-{$this->tag}", 'is_local' => false, 'state' => 'stopped', ...$live],
            ['id' => $silent, 'name' => "silent-{$this->tag}", 'is_local' => false, 'state' => 'unknown'],
        ], $body['pollers']);
        self::assertSame([
            ['id' => "broker-{$broker}", 'kind' => 'broker', 'name' => 'master', 'poller_id' => $central, 'is_outdated' => false],
            ['id' => "broker-{$module}", 'kind' => 'engine', 'name' => 'stopped-module', 'poller_id' => $legacy, 'failure' => 'not_published', 'is_outdated' => false],
            ['id' => "broker-{$broker}-1", 'kind' => 'database', 'name' => 'sql', 'is_outdated' => false],
            ['id' => 'server-203.0.113.9:5669', 'kind' => 'server', 'name' => '203.0.113.9:5669', 'is_outdated' => false],
        ], $body['nodes']);
        self::assertSame([
            ['source' => "broker-{$broker}", 'target' => "broker-{$broker}-1", 'name' => 'sql', 'state' => 'connected', 'events_per_second' => 5.8, 'queued_events' => 36, 'is_encrypted' => false],
            ['source' => "broker-{$module}", 'target' => 'server-203.0.113.9:5669', 'name' => 'to-central', 'state' => 'unknown', 'is_encrypted' => true],
        ], $body['links']);
    }

    public function testOldStatisticsDoNotTellTheStateOfALink(): void
    {
        $this->publishStatisticsOf('-1 day');
        $pollerId = $this->insertPoller('central', 1);
        $this->insertEndpoint($this->insertBroker($pollerId, 'master', isDaemon: true), 'output', 0, ['name' => 'sql', 'type' => 'sql']);
        $this->loginWithPollers($pollerId);

        $body = $this->request('GET', self::ENDPOINT)->toArray();

        self::assertIsArray($body['nodes']);
        self::assertIsArray($body['links']);
        self::assertSame([true, false], array_column($body['nodes'], 'is_outdated'));
        self::assertSame(['unknown'], array_column($body['links'], 'state'));
    }

    public function testItDoesNotTellWhetherALinkIsEncryptedWhenTheBrokersAgreeOnIt(): void
    {
        $this->publishStatisticsOf('now');
        $pollerId = $this->insertPoller('poller', 1);
        $broker = $this->insertBroker($pollerId, 'module', isDaemon: false);
        foreach (['auto', 'yes', 'no'] as $index => $tls) {
            $this->insertEndpoint($broker, 'output', $index, ['name' => $tls, 'type' => 'ipv4', 'port' => '5669', 'host' => '203.0.113.9', 'tls' => $tls]);
        }
        $this->loginWithPollers($pollerId);

        $body = $this->request('GET', self::ENDPOINT)->toArray();

        self::assertIsArray($body['links']);
        self::assertSame(['yes' => true, 'no' => false], array_column($body['links'], 'is_encrypted', 'name'));
        self::assertCount(3, $body['links']);
    }

    public function testAPollerOutOfTheAccessRightsIsAnAddressOnTheMap(): void
    {
        $this->publishStatisticsOf('now');
        $this->connection->update('nagios_server', ['localhost' => '0'], ['localhost' => '1']);
        // what a poller sends to an address no poller has goes to it
        $central = $this->insertPoller('central', 1, address: '127.0.0.1', isCentral: true);
        $visible = $this->insertPoller('visible', 2);
        $hidden = $this->insertPoller('hidden', 3, address: '192.0.2.77');
        $this->insertEndpoint($this->insertBroker($central, 'central-broker', isDaemon: true), 'input', 0, ['name' => 'in', 'type' => 'ipv4', 'port' => '5669']);
        $module = $this->insertBroker($visible, 'module', isDaemon: false);
        $this->insertEndpoint($module, 'output', 0, ['name' => 'out', 'type' => 'ipv4', 'port' => '5669', 'host' => '192.0.2.77']);
        $this->insertEndpoint($this->insertBroker($hidden, 'secret', isDaemon: true), 'input', 0, ['name' => 'in', 'type' => 'ipv4', 'port' => '5669']);
        $this->loginWithPollers($central, $visible);

        $body = $this->request('GET', self::ENDPOINT)->toArray();

        self::assertIsArray($body['pollers']);
        self::assertIsArray($body['nodes']);
        self::assertIsArray($body['links']);
        self::assertSame([$central, $visible], array_column($body['pollers'], 'id'));
        self::assertSame(['central-broker', 'module', '192.0.2.77:5669'], array_column($body['nodes'], 'name'));
        self::assertSame(['server-192.0.2.77:5669'], array_column($body['links'], 'target'));
    }

    public function testItTellsThatABrokerIsNotConfiguredToPublishItsStatistics(): void
    {
        $this->publishStatisticsOf('now');
        $pollerId = $this->insertPoller('poller', 1);
        $this->insertBroker($pollerId, 'silent', isDaemon: true, publishes: false);
        $this->loginWithPollers($pollerId);

        $body = $this->request('GET', self::ENDPOINT)->toArray();

        self::assertIsArray($body['nodes']);
        self::assertSame(['not_enabled'], array_column($body['nodes'], 'failure'));
    }

    public function testABbdoServerListensToTheAddressOfItsHost(): void
    {
        $this->publishStatisticsOf('now');
        $pollerId = $this->insertPoller('poller', 1);
        $server = $this->insertBroker($pollerId, 'server', isDaemon: true);
        $this->insertEndpoint($server, 'input', 0, ['name' => 'in', 'type' => 'bbdo_server', 'port' => '5669', 'host' => '0.0.0.0']);
        $client = $this->insertBroker($pollerId, 'client', isDaemon: false);
        $this->insertEndpoint($client, 'output', 0, ['name' => 'out', 'type' => 'bbdo_client', 'port' => '5669', 'host' => 'localhost']);
        $this->loginWithPollers($pollerId);

        $body = $this->request('GET', self::ENDPOINT)->toArray();

        self::assertIsArray($body['links']);
        self::assertSame([["broker-{$client}", "broker-{$server}"]], array_map(
            static fn (mixed $link): array => \is_array($link) ? [$link['source'], $link['target']] : [],
            array_values($body['links']),
        ));
    }

    private function publishStatisticsOf(string $time): void
    {
        self::getContainer()->set(BrokerStatisticsReaderInterface::class, new FakeBrokerStatisticsReader($time));
    }

    private function loginWithPollers(int ...$pollerIds): void
    {
        $contactId = $this->loginWithAccessTo(self::PAGE, $this->connection, "reader-{$this->tag}");
        foreach ($pollerIds as $pollerId) {
            $this->restrictToPoller($contactId, $pollerId);
        }
    }

    private function insertPoller(string $name, int $uid, bool $isActive = true, string $address = '192.0.2.1', bool $isCentral = false): int
    {
        $this->connection->insert('nagios_server', [
            'name' => "{$name}-{$this->tag}",
            'localhost' => $isCentral ? '1' : '0',
            'ns_activate' => $isActive ? '1' : '0',
            'is_default' => '0',
            'ns_ip_address' => $address,
            'uid' => $uid,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertInstance(int $instanceId, int $running, bool $isOutdated = false, int $lastAlive = 1791194400): void
    {
        $this->realtimeConnection->insert('instances', [
            'instance_id' => $instanceId,
            'name' => $this->tag,
            'running' => $running,
            'outdated' => (int) $isOutdated,
            'deleted' => 0,
            'version' => '26.10.1',
            'start_time' => 1791190800,
            'last_alive' => $lastAlive,
        ]);
    }

    private function insertAverage(int $instanceId, string $label, string $value): void
    {
        $this->realtimeConnection->insert('nagios_stats', ['instance_id' => $instanceId, 'stat_key' => 'Average', 'stat_label' => $label, 'stat_value' => $value]);
    }

    private function insertBroker(int $pollerId, string $name, bool $isDaemon, bool $isActive = true, bool $publishes = true): int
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

    /**
     * @param array<string, string> $values
     */
    private function insertEndpoint(int $brokerId, string $group, int $position, array $values): void
    {
        foreach ($values as $key => $value) {
            $this->connection->insert('cfg_centreonbroker_info', [
                'config_id' => $brokerId,
                'config_key' => $key,
                'config_value' => $value,
                'config_group' => $group,
                'config_group_id' => $position,
            ]);
        }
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
