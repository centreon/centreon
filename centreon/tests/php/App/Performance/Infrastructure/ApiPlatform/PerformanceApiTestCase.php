<?php

/*
 * Copyright 2005 - 2026 Centreon (https://www.centreon.com/)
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

namespace Tests\App\Performance\Infrastructure\ApiPlatform;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

/**
 * Full-HTTP tests of the Performance graphs API: rrdtool is replaced by FakeMetricSeriesReader; everything else is
 * the real stack.
 *
 * Fixtures: host A has "ping" (granted) and "disk" (not granted); host B has the same "ping" service id, not
 * granted, as a service attached through a host group would; a meta service, listed by its name to whom it is
 * granted; a business activity and a hidden service, never listed.
 */
abstract class PerformanceApiTestCase extends ApiTestCase
{
    protected const HOSTS = '/api/monitoring/performance/hosts';
    protected const SERVICES = '/api/monitoring/performance/services';
    protected const METRICS = '/api/monitoring/performance/metrics';
    protected const DATA = '/api/monitoring/performance/data';
    protected const SAVED_GRAPHS = '/api/monitoring/performance/saved_graphs';

    // topology pages whose hierarchy builds ROLE_MONITORING_PERFORMANCES_GRAPHS_RW
    protected const GRAPHS_TOPOLOGY_PAGES = [2, 204, 20401];
    protected const ACL_ACCESS_READ_WRITE = 1;
    protected const HOST_A = 990101;
    protected const HOST_B = 990102;
    protected const HOST_META = 990103;
    protected const HOST_HIDDEN = 990104;
    protected const HOST_BAM = 990105;
    protected const INSTANCE = 990001;
    protected const SERVICE_PING = 990201;
    protected const SERVICE_DISK = 990202;
    protected const SERVICE_META = 990203;
    protected const SERVICE_BA = 990204;
    protected const START = '2026-12-09T08:00:00.000Z';
    protected const END = '2026-12-10T08:00:00.000Z';

    protected Connection $connection;

    protected Connection $realTimeConnection;

    protected string $tag;

    /** @var array<string, int> index_data ids by fixture key */
    protected array $serviceIds = [];

    /** @var array<string, int> metric ids by fixture key */
    protected array $metricIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->tag = Uuid::v4()->toRfc4122();
        $this->seedMetrics();
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<array<string, mixed>>
     */
    protected function members(string $endpoint, array $query): array
    {
        $response = $this->request('GET', $endpoint, ['query' => $query]);
        self::assertResponseIsSuccessful();
        $member = $response->toArray()['member'] ?? null;
        Assert::isList($member);
        Assert::allIsArray($member);

        /** @var list<array<string, mixed>> $member */
        return $member;
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    protected function withoutJsonLd(array $items): array
    {
        return array_map(
            static fn (array $item): array => array_filter($item, static fn (string $key): bool => ! str_starts_with($key, '@'), ARRAY_FILTER_USE_KEY),
            $items,
        );
    }

    /**
     * The display of a saved graph, without the JSON-LD keys of its nested objects; null when it has none.
     *
     * @param array<mixed> $graph
     */
    protected function displayOf(array $graph): mixed
    {
        return $this->nestedOf($graph, 'display');
    }

    /**
     * The range of dates of a saved graph, without its JSON-LD keys; null when it has none.
     *
     * @param array<mixed> $graph
     */
    protected function customPeriodOf(array $graph): mixed
    {
        return $this->nestedOf($graph, 'custom_period');
    }

    /**
     * Logs in a new non-admin user, member of one access group that holds the Graphs menu right if asked, and the
     * given host and service pairs in the real-time ACL cache (a null service is a row for the host alone).
     *
     * @param list<array{int, int|null}> $grantedPairs
     */
    protected function loginAsUser(bool $withGraphsMenu, array $grantedPairs): void
    {
        $username = bin2hex(random_bytes(8));
        self::createApiUser($this->connection, $username, admin: false);
        $contactId = $this->connection->fetchOne('SELECT contact_id FROM contact WHERE contact_alias = ?', [$username]);
        Assert::numeric($contactId);

        $this->connection->insert('acl_groups', [
            'acl_group_name' => "perf-graphs-{$username}",
            'acl_group_alias' => "perf-graphs-{$username}",
            'acl_group_activate' => '1',
        ]);
        $aclGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $aclGroupId, 'contact_contact_id' => (int) $contactId]);

        if ($withGraphsMenu) {
            $this->connection->insert('acl_topology', [
                'acl_topo_name' => "perf-graphs-{$username}",
                'acl_topo_alias' => "perf-graphs-{$username}",
                'acl_topo_activate' => '1',
            ]);
            $aclTopologyId = (int) $this->connection->lastInsertId();
            $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $aclGroupId, 'acl_topology_id' => $aclTopologyId]);
            foreach (self::GRAPHS_TOPOLOGY_PAGES as $topologyPage) {
                $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = ?', [$topologyPage]);
                Assert::numeric($topologyId, "topology_page {$topologyPage} not found in fixtures");
                $this->connection->insert('acl_topology_relations', [
                    'topology_topology_id' => (int) $topologyId,
                    'acl_topo_id' => $aclTopologyId,
                    'access_right' => self::ACL_ACCESS_READ_WRITE,
                ]);
            }
        }

        foreach ($grantedPairs as [$hostId, $serviceId]) {
            $this->realTimeConnection->insert('centreon_acl', ['group_id' => $aclGroupId, 'host_id' => $hostId, 'service_id' => $serviceId]);
        }

        $this->login($username);
    }

    protected function seedMetrics(): void
    {
        $services = [
            'a-ping' => [self::HOST_A, "perf-a-{$this->tag}", self::SERVICE_PING, 'ping', '0'],
            'a-disk' => [self::HOST_A, "perf-a-{$this->tag}", self::SERVICE_DISK, 'disk', '0'],
            'b-ping' => [self::HOST_B, "perf-b-{$this->tag}", self::SERVICE_PING, 'ping', '0'],
            'meta' => [self::HOST_META, '_Module_Meta', self::SERVICE_META, "meta-{$this->tag}", '0'],
            'hidden' => [self::HOST_HIDDEN, "perf-hidden-{$this->tag}", self::SERVICE_PING, 'ping', '1'],
            'bam' => [self::HOST_BAM, '_Module_BAM_1', self::SERVICE_BA, "ba-{$this->tag}", '0'],
        ];
        foreach ($services as $key => [$hostId, $hostName, $serviceId, $description, $hidden]) {
            $this->realTimeConnection->insert('index_data', [
                'host_id' => $hostId,
                'host_name' => $hostName,
                'service_id' => $serviceId,
                'service_description' => $description,
                'hidden' => $hidden,
            ]);
            $this->serviceIds[$key] = (int) $this->realTimeConnection->lastInsertId();
        }

        $metrics = [
            'a-ping-rta' => ['a-ping', 'rta', 'ms', '0'],
            'a-ping-pl' => ['a-ping', 'pl', '%', '0'],
            'a-ping-secret' => ['a-ping', 'secret', '', '1'],
            'a-disk-used' => ['a-disk', 'used', 'B', '0'],
            'b-ping-rta' => ['b-ping', 'rta', 'ms', '0'],
            'meta-value' => ['meta', 'value', '', '0'],
            'hidden-rta' => ['hidden', 'rta', 'ms', '0'],
            'bam-value' => ['bam', 'value', '', '0'],
        ];
        foreach ($metrics as $key => [$service, $name, $unit, $hidden]) {
            $this->realTimeConnection->insert('metrics', [
                'index_id' => $this->serviceIds[$service],
                'metric_name' => $name,
                'unit_name' => $unit,
                'hidden' => $hidden,
            ]);
            $this->metricIds[$key] = (int) $this->realTimeConnection->lastInsertId();
        }

        // the name a meta service is given, its description being meta_<id>, kept on its real-time service
        $this->realTimeConnection->insert('instances', ['instance_id' => self::INSTANCE, 'name' => "perf-{$this->tag}"]);
        $this->realTimeConnection->insert('hosts', ['host_id' => self::HOST_META, 'name' => '_Module_Meta', 'instance_id' => self::INSTANCE]);
        $this->realTimeConnection->insert('services', [
            'host_id' => self::HOST_META,
            'service_id' => self::SERVICE_META,
            'description' => "meta-{$this->tag}",
            'display_name' => "Meta {$this->tag}",
        ]);
    }

    /**
     * @param array<string, mixed> $graph
     *
     * @return array<string, mixed>
     */
    protected function saveGraph(array $graph, bool $expectSuccess = true): array
    {
        $response = $this->request('POST', self::SAVED_GRAPHS, ['json' => $graph]);
        if ($expectSuccess) {
            self::assertResponseIsSuccessful();
        }

        /** @var array<string, mixed> */
        return $response->toArray(false);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function savedGraphs(): array
    {
        return $this->members(self::SAVED_GRAPHS, []);
    }

    /**
     * @param array<mixed> $graph
     */
    private function nestedOf(array $graph, string $key): mixed
    {
        $strip = static function (mixed $value) use (&$strip): mixed {
            if (! is_array($value)) {
                return $value;
            }
            $kept = array_filter($value, static fn (int|string $key): bool => ! is_string($key) || ! str_starts_with($key, '@'), ARRAY_FILTER_USE_KEY);

            return array_map($strip, $kept);
        };

        return $strip($graph[$key] ?? null);
    }
}
