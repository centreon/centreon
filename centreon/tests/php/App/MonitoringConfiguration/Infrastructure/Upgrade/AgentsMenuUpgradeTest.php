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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Upgrade;

use Adaptation\Database\Connection\Adapter\Dbal\DbalConnectionAdapter;
use Adaptation\Database\Connection\Model\ConnectionConfig;
use App\MonitoringConfiguration\Domain\Security\AgentConfigurationPermissionEnum;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Infrastructure\Dbal\DbalCredentialRepository;
use Centreon\Infrastructure\DatabaseConnection;
use Centreon\Infrastructure\Menu\MenuRepositoryRDB;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The upgrade moves the Agents menu where a fresh install puts it, and who had access to it keeps it.
 */
final class AgentsMenuUpgradeTest extends KernelTestCase
{
    private const UPGRADE_SCRIPTS = __DIR__ . '/../../../../../../www/install/php/Update-*.php';
    private const MENU_FILES = __DIR__ . '/../../../../../../src/Centreon/Infrastructure/Resources/sql/';
    private const LEGACY_PAGE = 60905;
    private const PAGE = 621;

    private Connection $connection;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideVisibilities(): iterable
    {
        yield 'central' => ['1'];

        yield 'remote server, where it is hidden' => ['0'];
    }

    #[DataProvider('provideVisibilities')]
    public function testTheUpgradeGivesTheMenuOfAFreshInstallAndASecondRunChangesNothing(string $isShown): void
    {
        $installed = $this->menu(self::PAGE);
        $this->restoreLegacyMenu($isShown);

        for ($run = 0; $run < 2; $run++) {
            $this->moveAgentsMenu();

            self::assertSame([...$installed, 'topology_show' => $isShown], $this->menu(self::PAGE));
            self::assertFalse($this->connection->fetchOne('SELECT 1 FROM topology WHERE topology_page = ?', [self::LEGACY_PAGE]));
        }
    }

    public function testTheMenuComesRightAfterThePollers(): void
    {
        $next = $this->connection->fetchOne(
            <<<'SQL'
                SELECT entry.topology_page
                FROM topology entry
                INNER JOIN topology pollers ON pollers.topology_page = 609
                WHERE entry.topology_parent = 6 AND entry.topology_page IS NOT NULL
                    AND entry.topology_group = pollers.topology_group AND entry.topology_order > pollers.topology_order
                ORDER BY entry.topology_order
                LIMIT 1
                SQL
        );

        self::assertEquals(self::PAGE, $next);
    }

    public function testTheContactsKeepTheirAccessAndTheirDefaultPage(): void
    {
        $this->restoreLegacyMenu('1');
        $granted = $this->contact('agents-granted', self::LEGACY_PAGE);
        $other = $this->contact('agents-other', 60901);
        $this->grant($granted, [6, 609, self::LEGACY_PAGE]);
        $this->grant($other, [6, 609, 60901]);

        $this->moveAgentsMenu();

        self::assertTrue($this->canManageAgents('agents-granted'));
        self::assertFalse($this->canManageAgents('agents-other'));
        self::assertEquals(
            [$granted => self::PAGE, $other => 60901],
            $this->connection->fetchAllKeyValue('SELECT contact_id, default_page FROM contact WHERE contact_id IN (?, ?)', [$granted, $other]),
        );
    }

    public function testTheUpgradeRemovesThePollersMenuLeftWithoutAnyPage(): void
    {
        $this->restoreLegacyMenu('1');
        $agentsOnly = $this->contact('agents-only', 1);
        $agentsAndPollers = $this->contact('agents-pollers', 1);
        $pollersOnly = $this->contact('pollers-only', 1);
        $this->grant($agentsOnly, [6, 609, self::LEGACY_PAGE]);
        $this->grant($agentsAndPollers, [6, 609, 60901, self::LEGACY_PAGE]);
        $this->grant($pollersOnly, [6, 609]);

        $this->moveAgentsMenu();

        self::assertSame([6, self::PAGE], $this->grantedPages($agentsOnly));
        self::assertSame([6, 609, self::PAGE, 60901], $this->grantedPages($agentsAndPollers));
        self::assertSame([6, 609], $this->grantedPages($pollersOnly));
    }

    /**
     * @return iterable<string, array{\Closure(Connection): void, \Closure(Connection): void}>
     */
    public static function provideRemoteConversions(): iterable
    {
        yield 'from the interface' => [
            static fn (Connection $connection) => self::menuRepository($connection)->disableCentralMenus(),
            static fn (Connection $connection) => self::menuRepository($connection)->enableCentralMenus(),
        ];

        yield 'from the command line' => [
            static fn (Connection $connection) => self::runMenuFile($connection, 'disablemenus.sql'),
            static fn (Connection $connection) => self::runMenuFile($connection, 'enablemenus.sql'),
        ];
    }

    /**
     * @param \Closure(Connection): void $convertToRemote
     * @param \Closure(Connection): void $convertToCentral
     */
    #[DataProvider('provideRemoteConversions')]
    public function testARemoteServerHidesTheMenu(\Closure $convertToRemote, \Closure $convertToCentral): void
    {
        $convertToRemote($this->connection);
        self::assertSame('0', $this->menu(self::PAGE)['topology_show']);

        $convertToCentral($this->connection);
        self::assertSame('1', $this->menu(self::PAGE)['topology_show']);
    }

    public function testTheUpgradeRunsTheStep(): void
    {
        self::assertMatchesRegularExpression('/^    \$moveAgentsMenu\(\);$/m', $this->upgradeScript());
    }

    /**
     * The repository, on the connection of the test: its own would write outside the transaction rolled back.
     */
    private static function menuRepository(Connection $connection): MenuRepositoryRDB
    {
        $database = self::createStub(DatabaseConnection::class);
        $database->method('query')->willReturnCallback(static function (string $query) use ($connection): false {
            $connection->executeStatement($query);

            return false;
        });

        return new MenuRepositoryRDB($database);
    }

    private static function runMenuFile(Connection $connection, string $file): void
    {
        $connection->executeStatement((string) file_get_contents(self::MENU_FILES . $file));
    }

    private function restoreLegacyMenu(string $isShown): void
    {
        $this->connection->update(
            'topology',
            ['topology_name' => 'Agent configurations', 'topology_parent' => 609, 'topology_page' => self::LEGACY_PAGE, 'topology_order' => 50, 'topology_show' => $isShown],
            ['topology_page' => self::PAGE],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function menu(int $page): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM topology WHERE topology_page = ?', [$page]);
        self::assertIsArray($row);

        return $row;
    }

    private function contact(string $alias, int $defaultPage): int
    {
        return $this->insert('contact', ['contact_name' => $alias, 'contact_alias' => $alias, 'contact_admin' => '0', 'contact_activate' => '1', 'default_page' => $defaultPage]);
    }

    /**
     * @param list<int> $pages
     */
    private function grant(int $contactId, array $pages): void
    {
        $groupId = $this->insert('acl_groups', ['acl_group_name' => "group-{$contactId}", 'acl_group_alias' => 'group', 'acl_group_activate' => '1']);
        $accessId = $this->insert('acl_topology', ['acl_topo_name' => "access-{$contactId}", 'acl_topo_activate' => '1']);
        foreach ($pages as $page) {
            $this->connection->insert('acl_topology_relations', ['topology_topology_id' => $this->menu($page)['topology_id'], 'acl_topo_id' => $accessId, 'access_right' => 1]);
        }
        $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $groupId, 'acl_topology_id' => $accessId]);
        $this->connection->insert('acl_group_contacts_relations', ['contact_contact_id' => $contactId, 'acl_group_id' => $groupId]);
    }

    /**
     * @return list<int>
     */
    private function grantedPages(int $contactId): array
    {
        $pages = $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT menu.topology_page
                FROM acl_topology_relations relation
                INNER JOIN acl_topology access ON access.acl_topo_id = relation.acl_topo_id
                INNER JOIN topology menu ON menu.topology_id = relation.topology_topology_id
                WHERE access.acl_topo_name = ?
                ORDER BY menu.topology_page
                SQL,
            ["access-{$contactId}"],
        );

        return array_map(static fn (mixed $page): int => is_numeric($page) ? (int) $page : 0, $pages);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insert(string $table, array $row): int
    {
        $this->connection->insert($table, $row);

        return (int) $this->connection->lastInsertId();
    }

    private function canManageAgents(string $username): bool
    {
        /** @var DbalCredentialRepository $repository */
        $repository = self::getContainer()->get(DbalCredentialRepository::class);

        return $repository->getByUsername($username)->isPermissionGranted(new Permission(AgentConfigurationPermissionEnum::CanReadAndWrite->value));
    }

    /**
     * The script that holds the step: each release renames Update-next.php and starts a new one.
     */
    private function upgradeScript(): string
    {
        $scripts = array_filter(
            array_map(static fn (string $file): string => (string) file_get_contents($file), glob(self::UPGRADE_SCRIPTS) ?: []),
            static fn (string $script): bool => str_contains($script, '$moveAgentsMenu = '),
        );
        self::assertCount(1, $scripts);

        return array_values($scripts)[0];
    }

    /**
     * Runs the step alone, as written: the whole script would also commit the test's transaction.
     */
    private function moveAgentsMenu(): void
    {
        $script = $this->upgradeScript();
        self::assertSame(1, preg_match('/^\$moveAgentsMenu = (function .+?^\});$/ms', $script, $step));
        preg_match_all('/^use [^;]+;$/m', $script, $imports);

        $params = $this->connection->getParams();
        $pearDB = DbalConnectionAdapter::createFromDbalConnection(
            $this->connection,
            new ConnectionConfig(
                host: (string) ($params['host'] ?? ''),
                user: (string) ($params['user'] ?? ''),
                password: (string) ($params['password'] ?? ''),
                databaseNameConfiguration: (string) ($params['dbname'] ?? ''),
                databaseNameRealTime: '',
            ),
        );
        $declare = eval(implode("\n", $imports[0]) . "\nreturn static fn (\$pearDB, \$errorMessage, \$version): \\Closure => {$step[1]};");
        self::assertInstanceOf(\Closure::class, $declare);
        $move = $declare($pearDB, '', 'test');
        self::assertInstanceOf(\Closure::class, $move);
        $move();
    }
}
