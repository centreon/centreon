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

namespace Centreon\Migrations\Configuration;

use App\Upgrade\Infrastructure\Migration\DmlMigration;
use Doctrine\DBAL\Schema\Schema;

/**
 * Adds the React "Performance graphs" page under Monitoring > Performances, shown only while the
 * "performance_graphs_v2" feature flag is on, and grants it to every ACL menu rule that grants the legacy
 * Graphs page: whoever sees today's graphs sees the new page, nobody else.
 *
 * Idempotent: the page is also part of insertTopology.sql for new platforms.
 */
final class Version20261210190000 extends DmlMigration
{
    private const NEW_PAGE = 20409;
    private const LEGACY_GRAPHS_PAGE = 20401;

    public function getDescription(): string
    {
        return 'Add the React Performance graphs page behind the performance_graphs_v2 feature flag';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "INSERT INTO topology (topology_name, topology_parent, topology_page, topology_order, topology_group,
                topology_url, topology_popup, topology_modules, topology_show, readonly, is_react, topology_feature_flag)
            SELECT 'Performance graphs', 204, :newPage, 11, 40, '/monitoring/performances/graphs', '0', '0', '1', '1',
                '1', 'performance_graphs_v2'
            FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM topology WHERE topology_page = :newPage)",
            ['newPage' => self::NEW_PAGE],
        );
        $this->addSql(
            'INSERT INTO acl_topology_relations (topology_topology_id, acl_topo_id, access_right)
            SELECT new_page.topology_id, legacy_rights.acl_topo_id, legacy_rights.access_right
            FROM acl_topology_relations legacy_rights
            INNER JOIN topology legacy_page
                ON legacy_page.topology_id = legacy_rights.topology_topology_id AND legacy_page.topology_page = :legacyPage
            INNER JOIN topology new_page ON new_page.topology_page = :newPage
            WHERE NOT EXISTS (
                SELECT 1 FROM (SELECT topology_topology_id, acl_topo_id FROM acl_topology_relations) granted
                WHERE granted.topology_topology_id = new_page.topology_id AND granted.acl_topo_id = legacy_rights.acl_topo_id
            )',
            ['legacyPage' => self::LEGACY_GRAPHS_PAGE, 'newPage' => self::NEW_PAGE],
        );
    }

    public function revert(Schema $schema): void
    {
        // its ACL menu rows go with it: acl_topology_relations cascades on delete
        $this->addSql('DELETE FROM topology WHERE topology_page = :newPage', ['newPage' => self::NEW_PAGE]);
    }
}
