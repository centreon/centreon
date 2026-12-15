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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform;

use Doctrine\DBAL\Connection;
use Webmozart\Assert\Assert;

/**
 * Logs in non-admin users holding the Monitoring > Performances > Curves page, and writes the curves, hosts and
 * services the tests read (needs ApiTestCase). Every row is written through the configuration connection, so it is
 * rolled back with the test.
 */
trait GraphCurveApiTestTrait
{
    // CentreonACL access rights, see Centreon\Domain\Repository\TopologyRepository
    public const ACL_ACCESS_READ_WRITE = 1;
    public const ACL_ACCESS_READ_ONLY = 2;

    // topology pages whose hierarchy builds ROLE_MONITORING_PERFORMANCES_CURVES_R[W] (www/install/insertTopology.sql)
    private const CURVES_TOPOLOGY_PAGES = [2, 204, 20405];

    private Connection $connection;

    private string $tag;

    private function setUpGraphCurveFixtures(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->tag = 'gc' . bin2hex(random_bytes(4));
    }

    /**
     * Logs in a new non-admin user whose only Access Group holds the Curves page with the given access right.
     *
     * @param ?int $accessRight null for no page at all
     *
     * @return int the user's Access Group
     */
    private function loginAsCurveUser(?int $accessRight): int
    {
        $alias = 'gcu' . bin2hex(random_bytes(6));
        self::createApiUser($this->connection, $alias, admin: false);
        $contactId = $this->connection->fetchOne('SELECT contact_id FROM contact WHERE contact_alias = :alias', ['alias' => $alias]);
        Assert::integerish($contactId);

        $this->connection->insert('acl_groups', ['acl_group_name' => "group-{$alias}", 'acl_group_alias' => "group-{$alias}", 'acl_group_activate' => '1']);
        $accessGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $accessGroupId, 'contact_contact_id' => (int) $contactId]);

        if ($accessRight !== null) {
            $this->connection->insert('acl_topology', ['acl_topo_name' => "topology-{$alias}", 'acl_topo_alias' => "topology-{$alias}", 'acl_topo_activate' => '1']);
            $aclTopologyId = (int) $this->connection->lastInsertId();
            $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $accessGroupId, 'acl_topology_id' => $aclTopologyId]);
            foreach (self::CURVES_TOPOLOGY_PAGES as $topologyPage) {
                $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = :page', ['page' => $topologyPage]);
                Assert::integerish($topologyId, "topology_page {$topologyPage} not found in fixtures");
                $this->connection->insert('acl_topology_relations', [
                    'topology_topology_id' => (int) $topologyId,
                    'acl_topo_id' => $aclTopologyId,
                    'access_right' => $accessRight,
                ]);
            }
        }

        $this->login($alias);

        return $accessGroupId;
    }

    /**
     * @param array<string, mixed> $columns overrides the defaults of a global curve
     */
    private function insertCurve(string $name, array $columns = []): int
    {
        $this->connection->insert('giv_components_template', array_merge([
            'name' => $name,
            'ds_name' => $name,
            'ds_color_line_mode' => '1',
            'ds_transparency' => '80',
            'ds_average' => '1',
            'default_tpl1' => '0',
        ], $columns));

        return (int) $this->connection->lastInsertId();
    }

    private function insertHost(string $name): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => '1', 'host_activate' => '1']);

        return (int) $this->connection->lastInsertId();
    }

    private function insertService(int $hostId, string $name): int
    {
        $this->connection->insert('service', ['service_description' => $name, 'service_register' => '1']);
        $serviceId = (int) $this->connection->lastInsertId();
        $this->connection->insert('host_service_relation', ['host_host_id' => $hostId, 'service_service_id' => $serviceId]);

        return $serviceId;
    }

    private function grantService(int $accessGroupId, int $hostId, int $serviceId): void
    {
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $realTimeDatabaseName = $realTimeConnection->getDatabase();
        Assert::stringNotEmpty($realTimeDatabaseName);

        $this->connection->executeStatement(
            sprintf(
                'INSERT INTO %s.centreon_acl (group_id, host_id, service_id) VALUES (:groupId, :hostId, :serviceId)',
                $this->connection->quoteSingleIdentifier($realTimeDatabaseName),
            ),
            ['groupId' => $accessGroupId, 'hostId' => $hostId, 'serviceId' => $serviceId],
        );
    }

    private function defaultCurveId(): int
    {
        $id = $this->connection->fetchOne("SELECT compo_id FROM giv_components_template WHERE default_tpl1 = '1' ORDER BY compo_id LIMIT 1");
        Assert::integerish($id, 'the installation has a default curve');

        return (int) $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function storedCurve(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM giv_components_template WHERE compo_id = :id', ['id' => $id]);
        Assert::isArray($row, "curve {$id} not stored");

        return $row;
    }

    /**
     * Drops the JSON-LD keys API Platform adds to every object (a type, an IRI or a random blank node id): they are
     * not part of the data contract.
     */
    private function withoutJsonLdKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $data = [];
        foreach ($value as $key => $item) {
            if (! is_string($key) || ! str_starts_with($key, '@')) {
                $data[$key] = $this->withoutJsonLdKeys($item);
            }
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $body an error answer: `message` holds one "[property path] message" line per violation
     *
     * @return array<string, string> the message of each violated property path, sorted by path
     */
    private function violations(array $body): array
    {
        $message = $body['message'] ?? '';
        Assert::string($message);
        preg_match_all('/^\[(?<path>[^\]]+)\] (?<message>.*)$/m', $message, $matches, PREG_SET_ORDER);

        $violations = [];
        foreach ($matches as $match) {
            $violations[$match['path']] = $match['message'];
        }
        ksort($violations);

        return $violations;
    }
}
