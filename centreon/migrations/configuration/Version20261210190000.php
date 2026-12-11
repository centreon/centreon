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
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\Schema;

/**
 * Monitoring > Performances > Graphs becomes the React page: the topology row of the legacy page is kept, its id,
 * its page number and so every ACL menu rule granting it, and now points at the React route. Keeping page 20401
 * also keeps old links working: main.php?p=20401 sends a page marked is_react to its React route. The hidden
 * sub-pages of the legacy page ("Chart split", "Chart periods") go with it, their ACL menu rows with them (on delete
 * cascade).
 *
 * Idempotent; new platforms get the same from insertTopology.sql. The revert restores the rows, not the ACL menu
 * rules that granted the sub-pages.
 */
final class Version20261210190000 extends DmlMigration
{
    private const GRAPHS_PAGE = 20401;
    private const REACT_URL = '/monitoring/performances/graphs';
    private const LEGACY_URL = './include/views/graphs/graphs.php';
    private const LEGACY_SUB_PAGES = [
        2040101 => ['Chart split', './include/views/graphs/graph-split.php'],
        2040102 => ['Chart periods', './include/views/graphs/graph-periods.php'],
    ];

    public function getDescription(): string
    {
        return 'Serve Monitoring > Performances > Graphs with the React page, keeping its ACL';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "UPDATE topology SET topology_url = :url, topology_url_opt = NULL, is_react = '1'
            WHERE topology_page = :page",
            ['url' => self::REACT_URL, 'page' => self::GRAPHS_PAGE],
        );
        $this->addSql(
            'DELETE FROM topology WHERE topology_page IN (:subPages)',
            ['subPages' => array_keys(self::LEGACY_SUB_PAGES)],
            ['subPages' => ArrayParameterType::INTEGER],
        );
    }

    public function revert(Schema $schema): void
    {
        $this->addSql(
            "UPDATE topology SET topology_url = :url, is_react = '0' WHERE topology_page = :page",
            ['url' => self::LEGACY_URL, 'page' => self::GRAPHS_PAGE],
        );
        foreach (self::LEGACY_SUB_PAGES as $page => [$name, $url]) {
            $this->addSql(
                "INSERT INTO topology (topology_name, topology_parent, topology_page, topology_order, topology_group,
                    topology_url, topology_popup, topology_modules, topology_show, readonly)
                SELECT :name, :parent, :page, 1, 1, :url, '0', '0', '0', '1'
                FROM DUAL
                WHERE NOT EXISTS (SELECT 1 FROM topology WHERE topology_page = :page)",
                ['name' => $name, 'parent' => self::GRAPHS_PAGE, 'page' => $page, 'url' => $url],
            );
        }
    }
}
