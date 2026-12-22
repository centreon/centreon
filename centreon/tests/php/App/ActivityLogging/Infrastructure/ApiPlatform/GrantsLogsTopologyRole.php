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

namespace Tests\App\ActivityLogging\Infrastructure\ApiPlatform;

use Doctrine\DBAL\Connection;

/**
 * Logs in non-admin API users holding the "Administration > Logs" topology role, bridged to
 * ActivityLogPermissionEnum by CredentialTransformer::LEGACY_PERMISSION_MAP. Used by the full-HTTP tests
 * of the activity log operations.
 *
 * Requires the using class to extend Tests\App\Shared\ApiTestCase (createApiUser(), login()).
 */
trait GrantsLogsTopologyRole
{
    // CentreonACL read-only access right, see Centreon\Domain\Repository\TopologyRepository
    private const ACL_ACCESS_READ_ONLY = 2;

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_LOGS_R
    private const LOGS_TOPOLOGY_PAGES = [5, 508];

    private function loginAsLogsReader(Connection $connection, string $alias): int
    {
        $this->createApiUser($connection, $alias, admin: false);
        $contactId = $this->contactIdOf($connection, $alias);

        $connection->insert('acl_groups', ['acl_group_name' => "logs-{$alias}", 'acl_group_alias' => "logs-{$alias}", 'acl_group_activate' => '1']);
        $aclGroupId = (int) $connection->lastInsertId();
        $connection->insert('acl_group_contacts_relations', ['acl_group_id' => $aclGroupId, 'contact_contact_id' => $contactId]);
        $connection->insert('acl_topology', ['acl_topo_name' => "logs-{$alias}", 'acl_topo_alias' => "logs-{$alias}", 'acl_topo_activate' => '1']);

        $aclTopologyId = (int) $connection->lastInsertId();
        $connection->insert('acl_group_topology_relations', ['acl_group_id' => $aclGroupId, 'acl_topology_id' => $aclTopologyId]);
        foreach (self::LOGS_TOPOLOGY_PAGES as $page) {
            $topologyId = $connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = :page', ['page' => $page]);
            \assert(is_numeric($topologyId));
            $connection->insert('acl_topology_relations', [
                'topology_topology_id' => (int) $topologyId,
                'acl_topo_id' => $aclTopologyId,
                'access_right' => self::ACL_ACCESS_READ_ONLY,
            ]);
        }

        $this->login($alias);

        return $contactId;
    }

    private function contactIdOf(Connection $connection, string $alias): int
    {
        $contactId = $connection->fetchOne('SELECT contact_id FROM contact WHERE contact_alias = :alias', ['alias' => $alias]);
        \assert(is_numeric($contactId));

        return (int) $contactId;
    }
}
