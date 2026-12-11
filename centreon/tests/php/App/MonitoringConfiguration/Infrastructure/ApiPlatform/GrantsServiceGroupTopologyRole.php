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
 * Creates non-admin API users holding the Services > Service Groups topology role, and scopes them (needs ApiTestCase).
 */
trait GrantsServiceGroupTopologyRole
{
    // topology pages whose hierarchy builds ROLE_CONFIGURATION_SERVICES_SERVICE_GROUPS_R[W] (www/install/insertTopology.sql)
    private const SERVICE_GROUPS_TOPOLOGY_PAGES = [6, 602, 60203];

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_ACL_RESOURCE_ACCESS_MANAGEMENT_RW (www/install/insertTopology.sql)
    private const RESOURCE_ACCESS_MANAGEMENT_TOPOLOGY_PAGES = [5, 502, 50206];

    // CentreonACL access rights, see Centreon\Domain\Repository\TopologyRepository
    private const ACL_ACCESS_READ_WRITE = 1;
    private const ACL_ACCESS_READ_ONLY = 2;

    /**
     * Logs in a new non-admin user holding the Service Groups page only, with the given access right.
     *
     * @param ?int $accessRight null for no topology access at all
     *
     * @return array{contactId: int, accessGroupId: int} the user's Access Group carries the page right
     */
    private function loginAsServiceGroupUser(Connection $connection, ?int $accessRight, string $tag): array
    {
        $username = bin2hex(random_bytes(8));
        self::createApiUser($connection, $username, admin: false);
        $contactId = $connection->fetchOne('SELECT contact_id FROM contact WHERE contact_alias = :alias', ['alias' => $username]);
        Assert::integerish($contactId);
        $contactId = (int) $contactId;

        $connection->insert('acl_groups', [
            'acl_group_name' => "topology-group-{$tag}",
            'acl_group_alias' => "topology-group-{$tag}",
            'acl_group_activate' => '1',
        ]);
        $accessGroupId = (int) $connection->lastInsertId();
        $connection->insert('acl_group_contacts_relations', ['acl_group_id' => $accessGroupId, 'contact_contact_id' => $contactId]);

        if ($accessRight !== null) {
            $connection->insert('acl_topology', [
                'acl_topo_name' => "topology-rule-{$tag}",
                'acl_topo_alias' => "topology-rule-{$tag}",
                'acl_topo_activate' => '1',
            ]);
            $aclTopologyId = (int) $connection->lastInsertId();
            $connection->insert('acl_group_topology_relations', ['acl_group_id' => $accessGroupId, 'acl_topology_id' => $aclTopologyId]);

            foreach (self::SERVICE_GROUPS_TOPOLOGY_PAGES as $topologyPage) {
                $topologyId = $connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = :page', ['page' => $topologyPage]);
                Assert::integerish($topologyId, "topology_page {$topologyPage} not found in fixtures");

                $connection->insert('acl_topology_relations', [
                    'topology_topology_id' => (int) $topologyId,
                    'acl_topo_id' => $aclTopologyId,
                    'access_right' => $accessRight,
                ]);
            }
        }

        $this->login($username);

        return ['contactId' => $contactId, 'accessGroupId' => $accessGroupId];
    }

    /**
     * Grants the Administration > ACL > Resource Access Management page read-write to the Access Group.
     */
    private function grantResourceAccessManagementPage(Connection $connection, int $accessGroupId, string $tag): void
    {
        $connection->insert('acl_topology', [
            'acl_topo_name' => "resource-access-management-{$tag}",
            'acl_topo_alias' => "resource-access-management-{$tag}",
            'acl_topo_activate' => '1',
        ]);
        $aclTopologyId = (int) $connection->lastInsertId();
        $connection->insert('acl_group_topology_relations', ['acl_group_id' => $accessGroupId, 'acl_topology_id' => $aclTopologyId]);

        foreach (self::RESOURCE_ACCESS_MANAGEMENT_TOPOLOGY_PAGES as $topologyPage) {
            $topologyId = $connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = :page', ['page' => $topologyPage]);
            Assert::integerish($topologyId, "topology_page {$topologyPage} not found in fixtures");

            $connection->insert('acl_topology_relations', [
                'topology_topology_id' => (int) $topologyId,
                'acl_topo_id' => $aclTopologyId,
                'access_right' => self::ACL_ACCESS_READ_WRITE,
            ]);
        }
    }

    /**
     * Grants the given service groups to the Access Group through an active ACL resource.
     *
     * @param list<int> $serviceGroupIds
     */
    private function grantServiceGroups(Connection $connection, int $accessGroupId, array $serviceGroupIds, string $tag): void
    {
        $connection->insert('acl_resources', [
            'acl_res_name' => "service-group-scope-{$tag}",
            'acl_res_alias' => "service-group-scope-{$tag}",
            'acl_res_activate' => '1',
        ]);
        $aclResourceId = (int) $connection->lastInsertId();
        $connection->insert('acl_res_group_relations', ['acl_res_id' => $aclResourceId, 'acl_group_id' => $accessGroupId]);

        foreach ($serviceGroupIds as $serviceGroupId) {
            $connection->insert('acl_resources_sg_relations', ['acl_res_id' => $aclResourceId, 'sg_id' => $serviceGroupId]);
        }
    }
}
