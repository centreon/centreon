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

namespace Tests\App\Security\Infrastructure\Dbal;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The menu accesses a new platform starts with, as insertACL.sql creates them on the menu of insertTopology.sql.
 */
final class DefaultMenuAccessesTest extends KernelTestCase
{
    private const FILE = __DIR__ . '/../../../../../../www/install/insertACL.sql';
    private const READ_WRITE = 1;
    private const READ_ONLY = 2;

    private Connection $connection;

    protected function setUp(): void
    {
        // the installation removes its folder once done
        if (! is_dir(\dirname(self::FILE))) {
            self::markTestSkipped('The platform is already installed.');
        }

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        $this->connection->executeStatement('DELETE FROM acl_topology');

        preg_match_all('/^INSERT INTO `acl_topology(?:_relations)?` .*?;$/ms', (string) file_get_contents(self::FILE), $statements);
        self::assertNotEmpty($statements[0]);
        foreach ($statements[0] as $statement) {
            $this->connection->executeStatement($statement);
        }
    }

    public function testEveryPageOfTheMenuIsInAMenuAccessOfItsOwnSubject(): void
    {
        $forgotten = $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT t.topology_page
                FROM topology t
                WHERE t.topology_page IS NOT NULL
                    AND t.topology_id NOT IN (
                        SELECT r.topology_topology_id
                        FROM acl_topology_relations r
                        INNER JOIN acl_topology a ON a.acl_topo_id = r.acl_topo_id
                        WHERE a.acl_topo_name NOT IN ('Full Access', 'Configuration Read-Only')
                    )
                SQL,
        );

        // modules may be installed in the test database: only the pages of the product are listed
        self::assertSame([], array_values(array_intersect($forgotten, $this->productPages())));
    }

    public function testEveryPageIsGivenWithTheMenusAboveIt(): void
    {
        self::assertSame([], $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT a.acl_topo_name, t.topology_page
                FROM acl_topology a
                INNER JOIN acl_topology_relations r ON r.acl_topo_id = a.acl_topo_id
                INNER JOIN topology t ON t.topology_id = r.topology_topology_id
                INNER JOIN topology parent ON parent.topology_page = t.topology_parent
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM acl_topology_relations above
                    WHERE above.acl_topo_id = a.acl_topo_id AND above.topology_topology_id = parent.topology_id
                )
                SQL,
        ));
    }

    public function testNoMenuAccessIsEmptyNorLinkedToAnAccessGroup(): void
    {
        self::assertStringNotContainsString('acl_group_topology_relations', (string) file_get_contents(self::FILE));
        self::assertSame([], $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT a.acl_topo_name
                FROM acl_topology a
                WHERE a.acl_topo_id NOT IN (SELECT r.acl_topo_id FROM acl_topology_relations r)
                SQL,
        ));
    }

    public function testOnlyTheOnesMeantForItGiveTheAccessRightsPages(): void
    {
        self::assertSame(['Access Rights Management', 'Full Access'], $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT DISTINCT a.acl_topo_name
                FROM acl_topology a
                INNER JOIN acl_topology_relations r ON r.acl_topo_id = a.acl_topo_id
                INNER JOIN topology t ON t.topology_id = r.topology_topology_id
                WHERE t.topology_page = 502 OR t.topology_parent = 502
                ORDER BY a.acl_topo_name
                SQL,
        ));
    }

    public function testTheReadOnlyMenuAccessLetsNothingBeChanged(): void
    {
        /** @var list<array{topology_page: int|string, readonly: string, access_right: int|string, is_only_a_menu: int|string}> $rights */
        $rights = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT t.topology_page, t.readonly, r.access_right, (t.topology_url IS NULL) AS is_only_a_menu
                FROM acl_topology a
                INNER JOIN acl_topology_relations r ON r.acl_topo_id = a.acl_topo_id
                INNER JOIN topology t ON t.topology_id = r.topology_topology_id
                WHERE a.acl_topo_name = 'Configuration Read-Only'
                SQL,
        );

        self::assertNotEmpty($rights);
        foreach ($rights as ['topology_page' => $page, 'readonly' => $readOnly, 'access_right' => $right, 'is_only_a_menu' => $isOnlyAMenu]) {
            // '1' tells that a page has no separate right to only read
            self::assertSame($readOnly === '1' ? self::READ_WRITE : self::READ_ONLY, (int) $right, "page {$page}");
            self::assertTrue($readOnly === '0' || (bool) $isOnlyAMenu, "page {$page} cannot be opened read-only");
        }
    }

    /**
     * @return list<string>
     */
    private function productPages(): array
    {
        $sql = (string) file_get_contents(\dirname(self::FILE) . '/insertTopology.sql');
        preg_match_all('/\b\d{1,7}\b/', $sql, $numbers);

        return array_values(array_unique($numbers[0]));
    }
}
