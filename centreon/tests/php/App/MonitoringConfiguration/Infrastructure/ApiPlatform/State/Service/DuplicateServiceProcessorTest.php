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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Service;

use Doctrine\DBAL\Connection;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\InsertsMonitoringConnectorTemplates;
use Tests\App\Shared\ApiTestCase;

/**
 * HTTP wiring of the service duplication: access gate, generated-name status, one end-to-end duplication.
 */
final class DuplicateServiceProcessorTest extends ApiTestCase
{
    use InsertsMonitoringConnectorTemplates;
    private const BASE_ENDPOINT = '/api/configuration/services';
    private const READ_AND_WRITE = 1;
    private const READ_ONLY = 2;
    private const RELATIONS_NOT_COPIED = [
        'escalation_service_relation',
        'dependency_serviceParent_relation',
        'dependency_serviceChild_relation',
        'downtime_service_relation',
    ];

    private Connection $connection;

    private Connection $realTimeConnection;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->tag = 'svcdup' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $this->dropMonitoringConnectorTables($this->connection);
        parent::tearDown();
    }

    public function testItIsForbiddenWithoutTheServiceWriteRight(): void
    {
        $hostId = $this->insertHost($this->insertPoller());
        $serviceId = $this->insertService('ping', $hostId);
        $username = 'service-reader-' . $this->tag;
        $this->createApiUser($this->connection, $username, admin: false);
        $contactId = $this->connection->fetchOne('SELECT contact_id FROM contact WHERE contact_alias = :alias', ['alias' => $username]);
        \assert(is_numeric($contactId));
        $this->grantServicesByHostTopologyRole((int) $contactId, self::READ_ONLY);

        $this->login($username);
        $this->request('POST', self::BASE_ENDPOINT . "/{$serviceId}/_duplicate");

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to duplicate services']);
        self::assertSame([], $this->serviceNamesOnHost($hostId, 'ping\_%'));
    }

    public function testItReturns404WhenTheServiceDoesNotExist(): void
    {
        $this->login();

        $this->request('POST', self::BASE_ENDPOINT . '/2147483000/_duplicate');

        self::assertResponseStatusCodeSame(404);
        self::assertJsonContains(['message' => 'One or more services do not exist.']);
    }

    public function testItReturns404WhenTheServiceIsOutsideTheActorAclScope(): void
    {
        $hostId = $this->insertHost($this->insertPoller());
        $serviceId = $this->insertService('ping', $hostId);
        $username = 'service-writer-' . $this->tag;
        $this->createApiUser($this->connection, $username, admin: false);
        $contactId = $this->connection->fetchOne('SELECT contact_id FROM contact WHERE contact_alias = :alias', ['alias' => $username]);
        \assert(is_numeric($contactId));
        $this->grantServicesByHostTopologyRole((int) $contactId, self::READ_AND_WRITE);

        $this->login($username);
        $this->request('POST', self::BASE_ENDPOINT . "/{$serviceId}/_duplicate");

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->serviceNamesOnHost($hostId, 'ping\_%'));
    }

    public function testItRejectsAServiceWhoseTemplateTheLicenseNoLongerAllows(): void
    {
        $hostId = $this->insertHost($this->insertPoller());
        $serviceId = $this->insertService('ping', $hostId);
        $this->connection->insert('service', ['service_description' => 'connector-' . $this->tag, 'service_register' => '0']);
        $templateId = (int) $this->connection->lastInsertId();
        $this->connection->update('service', ['service_template_model_stm_id' => $templateId], ['service_id' => $serviceId]);
        $this->insertMonitoringConnectorServiceTemplates($this->connection, $templateId);

        $this->login();
        $this->request('POST', self::BASE_ENDPOINT . "/{$serviceId}/_duplicate");

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'The license host limit is reached: service templates coming from Monitoring Connectors cannot be used.']);
        self::assertSame([], $this->serviceNamesOnHost($hostId, 'ping\_%'));
    }

    public function testItReturns409WhenEverySuffixedNameIsTaken(): void
    {
        $hostId = $this->insertHost($this->insertPoller());
        $serviceId = $this->insertService('ping', $hostId);
        foreach (range(1, 999) as $index) {
            $this->insertService("ping_{$index}", $hostId);
        }

        $this->login();
        $this->request('POST', self::BASE_ENDPOINT . "/{$serviceId}/_duplicate");

        self::assertResponseStatusCodeSame(409);
        self::assertCount(999, $this->serviceNamesOnHost($hostId, 'ping\_%'));
    }

    public function testItCopiesTheSourceRealtimeAclRowsOntoTheCopy(): void
    {
        $hostId = $this->insertHost($this->insertPoller());
        $serviceId = $this->insertService('ping', $hostId);
        $this->connection->insert('acl_groups', [
            'acl_group_name' => 'realtime-' . $this->tag,
            'acl_group_alias' => 'realtime-' . $this->tag,
            'acl_group_activate' => '1',
        ]);
        $groupId = (int) $this->connection->lastInsertId();
        $this->realTimeConnection->insert('centreon_acl', ['group_id' => $groupId, 'host_id' => $hostId, 'service_id' => $serviceId]);

        $this->login();
        $this->request('POST', self::BASE_ENDPOINT . "/{$serviceId}/_duplicate");

        self::assertResponseStatusCodeSame(204);
        $copyId = $this->connection->fetchOne(
            "SELECT s.service_id FROM service s
                INNER JOIN host_service_relation hsr ON hsr.service_service_id = s.service_id
                WHERE hsr.host_host_id = ? AND s.service_description = 'ping_1'",
            [$hostId],
        );
        \assert(is_numeric($copyId));
        self::assertSame(
            [$groupId],
            array_map(
                static fn (mixed $id): int => is_numeric($id) ? (int) $id : throw new \UnexpectedValueException(),
                $this->realTimeConnection->fetchFirstColumn(
                    'SELECT group_id FROM centreon_acl WHERE host_id = ? AND service_id = ?',
                    [$hostId, (int) $copyId],
                ),
            ),
        );
    }

    public function testItDuplicatesTheServiceWithTheFirstFreeSuffix(): void
    {
        $hostId = $this->insertHost($this->insertPoller());
        $serviceId = $this->insertService('ping', $hostId);
        $this->insertRelationsNotCopied($serviceId, $hostId);

        $this->login();
        $response = $this->request('POST', self::BASE_ENDPOINT . "/{$serviceId}/_duplicate", [
            'json' => ['count' => 3, 'name' => 'other'],
        ]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $response->getContent());
        self::assertSame(['ping_1'], $this->serviceNamesOnHost($hostId, 'ping\_%'));
        self::assertSame([], $this->serviceNamesOnHost($hostId, 'other'));

        $copyId = $this->connection->fetchOne(
            "SELECT s.service_id FROM service s
                INNER JOIN host_service_relation hsr ON hsr.service_service_id = s.service_id
                WHERE hsr.host_host_id = ? AND s.service_description = 'ping_1'",
            [$hostId],
        );
        \assert(is_numeric($copyId));
        foreach ([...self::RELATIONS_NOT_COPIED, 'acl_resources_service_relations'] as $table) {
            self::assertFalse(
                $this->connection->fetchOne("SELECT 1 FROM {$table} WHERE service_service_id = ?", [(int) $copyId]),
                $table,
            );
        }
    }

    public function testItReturns422WhenNoSuffixedNameCanFit(): void
    {
        $hostId = $this->insertHost($this->insertPoller());
        $serviceId = $this->insertService(str_repeat('x', 200), $hostId);

        $this->login();
        $this->request('POST', self::BASE_ENDPOINT . "/{$serviceId}/_duplicate");

        self::assertResponseStatusCodeSame(422);
        self::assertJsonContains(['message' => 'The duplicated service name would exceed the maximum length.']);
    }

    /**
     * @return list<string>
     */
    private function serviceNamesOnHost(int $hostId, string $namePattern): array
    {
        $names = $this->connection->fetchFirstColumn(
            'SELECT s.service_description FROM service s
                INNER JOIN host_service_relation hsr ON hsr.service_service_id = s.service_id
                WHERE hsr.host_host_id = ? AND s.service_description LIKE ?
                ORDER BY s.service_description',
            [$hostId, $namePattern],
        );

        return array_map(
            static fn (mixed $name): string => is_string($name) ? $name : throw new \UnexpectedValueException(),
            $names,
        );
    }

    private function insertRelationsNotCopied(int $serviceId, int $hostId): void
    {
        $this->connection->insert('escalation', ['esc_name' => 'esc-' . $this->tag]);
        $this->connection->insert('escalation_service_relation', [
            'escalation_esc_id' => (int) $this->connection->lastInsertId(),
            'service_service_id' => $serviceId,
            'host_host_id' => $hostId,
        ]);
        foreach (['dependency_serviceParent_relation', 'dependency_serviceChild_relation'] as $table) {
            $this->connection->insert('dependency', ['dep_name' => "{$table}-{$this->tag}"]);
            $this->connection->insert($table, [
                'dependency_dep_id' => (int) $this->connection->lastInsertId(),
                'service_service_id' => $serviceId,
                'host_host_id' => $hostId,
            ]);
        }
        $this->connection->insert('downtime', ['dt_name' => 'dt-' . $this->tag]);
        $this->connection->insert('downtime_service_relation', [
            'dt_id' => (int) $this->connection->lastInsertId(),
            'service_service_id' => $serviceId,
            'host_host_id' => $hostId,
        ]);
        $this->connection->insert('acl_groups', [
            'acl_group_name' => 'acl-' . $this->tag,
            'acl_group_alias' => 'acl-' . $this->tag,
            'acl_group_activate' => '1',
        ]);
        $this->connection->insert('acl_resources_service_relations', [
            'acl_group_id' => (int) $this->connection->lastInsertId(),
            'service_service_id' => $serviceId,
        ]);
    }

    private function grantServicesByHostTopologyRole(int $contactId, int $accessRight): void
    {
        $this->connection->insert('acl_groups', [
            'acl_group_name' => 'service-group-' . $this->tag,
            'acl_group_alias' => 'service-group-' . $this->tag,
            'acl_group_activate' => '1',
        ]);
        $groupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $groupId, 'contact_contact_id' => $contactId]);

        $this->connection->insert('acl_topology', [
            'acl_topo_name' => 'service-rule-' . $this->tag,
            'acl_topo_alias' => 'service-rule-' . $this->tag,
            'acl_topo_activate' => '1',
        ]);
        $topologyRuleId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $groupId, 'acl_topology_id' => $topologyRuleId]);

        foreach ([6, 602, 60201] as $topologyPage) {
            $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = ?', [$topologyPage]);
            \assert(is_numeric($topologyId), "topology_page {$topologyPage} not found in fixtures");
            $this->connection->insert('acl_topology_relations', [
                'topology_topology_id' => (int) $topologyId,
                'acl_topo_id' => $topologyRuleId,
                'access_right' => $accessRight,
            ]);
        }
    }

    private function insertPoller(): int
    {
        $this->connection->insert('nagios_server', [
            'name' => 'poller-' . $this->tag,
            'ns_ip_address' => '127.0.0.1',
            'uid' => random_int(1, \PHP_INT_MAX),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertHost(int $pollerId): int
    {
        $this->connection->insert('host', [
            'host_name' => 'host-' . $this->tag,
            'host_address' => '127.0.0.1',
            'host_activate' => '1',
            'host_register' => '1',
        ]);
        $hostId = (int) $this->connection->lastInsertId();
        $this->connection->insert('ns_host_relation', ['host_host_id' => $hostId, 'nagios_server_id' => $pollerId]);

        return $hostId;
    }

    private function insertService(string $description, int $hostId): int
    {
        $this->connection->insert('service', ['service_description' => $description, 'service_register' => '1']);
        $serviceId = (int) $this->connection->lastInsertId();
        $this->connection->insert('host_service_relation', ['host_host_id' => $hostId, 'service_service_id' => $serviceId]);

        return $serviceId;
    }
}
