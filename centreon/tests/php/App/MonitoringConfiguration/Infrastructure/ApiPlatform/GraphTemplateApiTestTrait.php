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
 * Logs in non-admin users holding the Monitoring > Performances > Templates page, and writes the templates the tests
 * read (needs ApiTestCase). Every row is written through the configuration connection, so it is rolled back with the
 * test.
 */
trait GraphTemplateApiTestTrait
{
    // CentreonACL access rights, see Centreon\Domain\Repository\TopologyRepository
    public const ACL_ACCESS_READ_WRITE = 1;
    public const ACL_ACCESS_READ_ONLY = 2;

    // topology pages whose hierarchy builds ROLE_MONITORING_PERFORMANCES_TEMPLATES_R[W] (www/install/insertTopology.sql)
    private const TEMPLATES_TOPOLOGY_PAGES = [2, 204, 20404];

    private Connection $connection;

    private string $tag;

    private function setUpGraphTemplateFixtures(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->tag = 'gt' . bin2hex(random_bytes(4));
    }

    /**
     * Logs in a new non-admin user whose only Access Group holds the Templates page with the given access right.
     *
     * @param ?int $accessRight null for no page at all
     */
    private function loginAsGraphTemplateUser(?int $accessRight): void
    {
        $alias = 'gtu' . bin2hex(random_bytes(6));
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
            foreach (self::TEMPLATES_TOPOLOGY_PAGES as $topologyPage) {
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
    }

    /**
     * @param array<string, mixed> $columns
     */
    private function insertGraphTemplate(string $name, array $columns = []): int
    {
        $this->connection->insert('giv_graphs_template', $columns + ['name' => $name, 'base' => 1000, 'default_tpl1' => '0']);

        return (int) $this->connection->lastInsertId();
    }

    private function defaultGraphTemplateId(): int
    {
        $id = $this->connection->fetchOne("SELECT graph_id FROM giv_graphs_template WHERE default_tpl1 = '1' ORDER BY graph_id LIMIT 1");
        Assert::integerish($id, 'the installation has a default graph template');

        return (int) $id;
    }

    /**
     * The stored row, its numbers read as numbers whatever the driver returns.
     *
     * @return array<string, mixed>
     */
    private function storedGraphTemplate(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM giv_graphs_template WHERE graph_id = :id', ['id' => $id]);
        Assert::isArray($row, "graph template {$id} not stored");
        foreach (['graph_id' => 'intval', 'width' => 'intval', 'height' => 'intval', 'base' => 'intval', 'size_to_max' => 'intval', 'lower_limit' => 'floatval', 'upper_limit' => 'floatval'] as $column => $cast) {
            if ($row[$column] !== null) {
                Assert::numeric($row[$column]);
                $row[$column] = $cast($row[$column]);
            }
        }

        return $row;
    }

    /**
     * The id at the end of a graph template IRI.
     */
    private function idFromIri(mixed $iri): int
    {
        Assert::string($iri);
        Assert::regex($iri, '#^/api/configuration/graph_templates/\d+$#');

        return (int) basename($iri);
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
