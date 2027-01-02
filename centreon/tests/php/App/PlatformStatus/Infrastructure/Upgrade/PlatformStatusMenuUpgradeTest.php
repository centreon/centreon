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

namespace Tests\App\PlatformStatus\Infrastructure\Upgrade;

use Adaptation\Database\Connection\Adapter\Dbal\DbalConnectionAdapter;
use Adaptation\Database\Connection\Model\ConnectionConfig;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The upgrade serves the pages of Administration > Platform Status with React, as a fresh install does.
 */
final class PlatformStatusMenuUpgradeTest extends KernelTestCase
{
    private const UPGRADE_SCRIPT = __DIR__ . '/../../../../../../www/install/php/Update-next.php';
    private const FRESH_INSTALL_SCRIPT = __DIR__ . '/../../../../../../www/install/insertTopology.sql';
    private const ROUTE_MAP = __DIR__ . '/../../../../../../www/front_src/src/reactRoutes/routeMap.ts';
    private const LEGACY_URL = './include/Administration/brokerPerformance/brokerPerformance.php';
    private const PARENT_LABEL = 'Administration > Platform Status';
    private const PARENT_PAGE = 505;

    private Connection $connection;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
    }

    /**
     * @return iterable<string, array{int, string, string, string}>
     */
    public static function providePages(): iterable
    {
        yield 'broker' => [50501, 'Broker Statistics', '/administration/platform-status/broker-statistics', 'brokerStatistics'];

        yield 'engine' => [50502, 'Engine Statistics', '/administration/platform-status/engine-statistics', 'engineStatistics'];
    }

    #[DataProvider('providePages')]
    public function testTheUpgradeGivesTheMenuTheRowsOfAFreshInstallAndASecondRunChangesNothing(int $page, string $name, string $url): void
    {
        foreach ([$page, self::PARENT_PAGE] as $legacyPage) {
            $this->connection->update('topology', ['topology_url' => self::LEGACY_URL, 'topology_url_opt' => '&o=x', 'is_react' => '0', 'topology_show' => '1'], ['topology_page' => $legacyPage]);
        }
        $before = $this->menu($page);
        $parentBefore = $this->menu(self::PARENT_PAGE);

        for ($run = 0; $run < 2; $run++) {
            $this->declaredClosure('switchPageToReact')($page, $url, self::PARENT_LABEL . " > {$name}");
            $this->declaredClosure('hideMenu')($page, self::PARENT_LABEL . " > {$name}");
            $this->declaredClosure('clearMenuUrl')(self::PARENT_PAGE, self::PARENT_LABEL);

            // the same rows, so the menu access rights still apply
            self::assertSame([...$before, 'topology_url' => $url, 'topology_url_opt' => null, 'is_react' => '1', 'topology_show' => '0'], $this->menu($page));
            self::assertSame([...$parentBefore, 'topology_url' => null, 'topology_url_opt' => null], $this->menu(self::PARENT_PAGE));
        }

        $installed = $this->freshInstallRow($page);
        self::assertSame([$name, $url, '1', '0'], [$installed['topology_name'], $installed['topology_url'], $installed['is_react'], $installed['topology_show']]);
        self::assertNull($this->freshInstallRow(self::PARENT_PAGE)['topology_url']);
    }

    public function testTheUpgradeServesDatabasesWithItsReactPageAndKeepsItInTheMenu(): void
    {
        $url = '/administration/platform-status/databases';
        $this->connection->update('topology', ['topology_url' => self::LEGACY_URL, 'topology_url_opt' => '&o=x', 'is_react' => '0'], ['topology_page' => 50503]);
        $before = $this->menu(50503);

        for ($run = 0; $run < 2; $run++) {
            $this->declaredClosure('switchPageToReact')(50503, $url, self::PARENT_LABEL . ' > Databases');

            self::assertSame([...$before, 'topology_url' => $url, 'topology_url_opt' => null, 'is_react' => '1'], $this->menu(50503));
        }

        $installed = $this->freshInstallRow(50503);
        self::assertSame(['Databases', $url, '1', '1'], [$installed['topology_name'], $installed['topology_url'], $installed['is_react'], $installed['topology_show']]);
        self::assertStringContainsString("databases: '{$url}'", (string) file_get_contents(self::ROUTE_MAP));
    }

    public function testTheUpgradeAddsThePollerPerformanceMenuOnce(): void
    {
        $this->connection->delete('topology', ['topology_page' => 50504]);

        $this->declaredClosure('addPollerPerformanceMenu')();
        $added = $this->menu(50504);
        $this->connection->update('topology', ['topology_show' => '0'], ['topology_page' => 50504]);
        $this->declaredClosure('addPollerPerformanceMenu')();

        $installed = $this->freshInstallRow(50504);
        foreach (['topology_name', 'topology_parent', 'topology_url', 'is_react', 'topology_show', 'readonly'] as $column) {
            self::assertEquals($installed[$column], $added[$column], $column);
        }
        self::assertSame([...$added, 'topology_show' => '0'], $this->menu(50504));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM topology WHERE topology_page = 50504'));
        self::assertStringContainsString("pollerPerformance: '" . $installed['topology_url'] . "'", (string) file_get_contents(self::ROUTE_MAP));
    }

    public function testTheUpgradeGrantsPollerPerformanceToWhoSeesBothPagesOnly(): void
    {
        $this->connection->delete('topology', ['topology_page' => 50504]);
        $this->declaredClosure('addPollerPerformanceMenu')();

        $grant = function (string $name, array $rights): int {
            $this->connection->insert('acl_topology', ['acl_topo_name' => $name, 'acl_topo_activate' => '1']);
            $accessId = (int) $this->connection->lastInsertId();
            foreach ($rights as $page => $right) {
                $this->connection->insert('acl_topology_relations', ['topology_topology_id' => $this->menu($page)['topology_id'], 'acl_topo_id' => $accessId, 'access_right' => $right]);
            }

            return $accessId;
        };
        $both = $grant('both', [50501 => 1, 50502 => 2]);
        $brokerOnly = $grant('broker-only', [50501 => 1]);
        $oneRefused = $grant('one-refused', [50501 => 1, 50502 => 0]);

        $this->declaredClosure('grantPollerPerformance')();
        $this->declaredClosure('grantPollerPerformance')();

        self::assertEquals([1, 0, 0], array_map(
            fn (int $id): mixed => $this->connection->fetchOne(
                'SELECT COUNT(*) FROM acl_topology_relations WHERE acl_topo_id = ? AND topology_topology_id = ? AND access_right = 1',
                [$id, $this->menu(50504)['topology_id']],
            ),
            [$both, $brokerOnly, $oneRefused],
        ));
    }

    public function testTheContactsThatOpenedOnThePagesOpenOnPollerPerformanceWhenTheyMay(): void
    {
        $contact = fn (string $alias, ?int $page, string $isAdmin = '0', ?int $templateId = null, int $isContact = 1): int => $this->insert('contact', [
            'contact_name' => $alias,
            'contact_alias' => $alias,
            'contact_admin' => $isAdmin,
            'contact_register' => $isContact,
            'contact_template_id' => $templateId,
            'default_page' => $page,
        ]);
        $giveAccess = function (int $contactId, string $isGroupActive = '1', string $isAccessActive = '1', int $right = 1): void {
            $groupId = $this->insert('acl_groups', ['acl_group_name' => "group-{$contactId}", 'acl_group_alias' => 'group', 'acl_group_activate' => $isGroupActive]);
            $accessId = $this->insert('acl_topology', ['acl_topo_name' => "access-{$contactId}", 'acl_topo_activate' => $isAccessActive]);
            $this->connection->insert('acl_topology_relations', ['topology_topology_id' => $this->menu(50504)['topology_id'], 'acl_topo_id' => $accessId, 'access_right' => $right]);
            $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $groupId, 'acl_topology_id' => $accessId]);
            $this->connection->insert('acl_group_contacts_relations', ['contact_contact_id' => $contactId, 'acl_group_id' => $groupId]);
        };

        $groupId = $this->insert('acl_groups', ['acl_group_name' => 'performance', 'acl_group_alias' => 'performance', 'acl_group_activate' => '1']);
        $accessId = $this->insert('acl_topology', ['acl_topo_name' => 'performance', 'acl_topo_activate' => '1']);
        $this->connection->insert('acl_topology_relations', ['topology_topology_id' => $this->menu(50504)['topology_id'], 'acl_topo_id' => $accessId, 'access_right' => 2]);
        $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $groupId, 'acl_topology_id' => $accessId]);

        $contactGroupId = $this->insert('contactgroup', ['cg_name' => 'performance', 'cg_alias' => 'performance']);
        $this->connection->insert('acl_group_contactgroups_relations', ['cg_cg_id' => $contactGroupId, 'acl_group_id' => $groupId]);

        $direct = $contact('direct', 50501);
        $this->connection->insert('acl_group_contacts_relations', ['contact_contact_id' => $direct, 'acl_group_id' => $groupId]);
        $throughGroup = $contact('through-group', self::PARENT_PAGE);
        $this->connection->insert('contactgroup_contact_relation', ['contact_contact_id' => $throughGroup, 'contactgroup_cg_id' => $contactGroupId]);
        $grantedTemplate = $contact('granted-template', null, isContact: 0);
        $giveAccess($grantedTemplate);
        $middleTemplate = $contact('middle-template', null, templateId: $grantedTemplate, isContact: 0);
        $disabledGroup = $contact('disabled-group', self::PARENT_PAGE);
        $giveAccess($disabledGroup, isGroupActive: '0');
        $disabledAccess = $contact('disabled-access', self::PARENT_PAGE);
        $giveAccess($disabledAccess, isAccessActive: '0');
        $refused = $contact('refused', self::PARENT_PAGE);
        $giveAccess($refused, right: 0);
        $looping = $contact('looping', self::PARENT_PAGE);
        $this->connection->update('contact', ['contact_template_id' => $looping], ['contact_id' => $looping]);
        $expected = [
            $direct => 50504,
            $contact('through-template', self::PARENT_PAGE, templateId: $middleTemplate) => 50504,
            $contact('template', self::PARENT_PAGE, isContact: 0) => 50504,
            $contact('template-on-hidden-page', 50501, isContact: 0) => 50501,
            $disabledGroup => null,
            $disabledAccess => null,
            $refused => null,
            $looping => null,
            $throughGroup => 50504,
            $contact('admin', 50502, isAdmin: '1') => 50504,
            $contact('not-granted-on-parent', self::PARENT_PAGE) => null,
            // hidden, though it still opens
            $contact('not-granted', 50501) => 50501,
            $contact('elsewhere', 103, isAdmin: '1') => 103,
            $contact('anywhere', null) => null,
        ];

        $this->declaredClosure('moveDefaultPages')();

        self::assertEquals(
            $expected,
            array_combine(array_keys($expected), array_map(
                fn (int $id): mixed => $this->connection->fetchOne('SELECT default_page FROM contact WHERE contact_id = ?', [$id]),
                array_keys($expected),
            )),
        );
    }

    public function testTheUpgradeCallsEachStep(): void
    {
        $script = (string) file_get_contents(self::UPGRADE_SCRIPT);

        $calls = [
            '$addPollerPerformanceMenu();',
            '$grantPollerPerformance();',
            "\$clearMenuUrl(505, '" . self::PARENT_LABEL . "');",
            "\$switchPageToReact(50503, '/administration/platform-status/databases', '" . self::PARENT_LABEL . " > Databases');",
        ];
        foreach (self::providePages() as [$page, $name, $url]) {
            $calls[] = "\$switchPageToReact({$page}, '{$url}', '" . self::PARENT_LABEL . " > {$name}');";
            $calls[] = "\$hideMenu({$page}, '" . self::PARENT_LABEL . " > {$name}');";
        }
        foreach ($calls as $call) {
            self::assertMatchesRegularExpression('/^\s+' . preg_quote($call, '/') . '$/m', $script);
        }

        // each one needs what the one before did
        self::assertMatchesRegularExpression(
            '/^\s+\$addPollerPerformanceMenu\(\);\s+\$grantPollerPerformance\(\);.+^\s+\$moveDefaultPages\(\);$/ms',
            $script,
        );
    }

    #[DataProvider('providePages')]
    public function testTheMenuLeadsToTheRouteOfThePage(int $page, string $name, string $url, string $route): void
    {
        self::assertStringContainsString("{$route}: '{$url}'", (string) file_get_contents(self::ROUTE_MAP));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insert(string $table, array $row): int
    {
        $this->connection->insert($table, $row);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return array<string, mixed>
     */
    private function menu(int $page): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT topology_id, topology_name, topology_parent, topology_url, topology_url_opt, is_react, topology_show, readonly FROM topology WHERE topology_page = ?',
            [$page],
        );
        self::assertIsArray($row);

        return $row;
    }

    /**
     * The topology row the fresh install inserts for the page, its unquoted values by column; NULL as null.
     *
     * @return array<string, ?string>
     */
    private function freshInstallRow(int $page): array
    {
        $script = file_get_contents(self::FRESH_INSTALL_SCRIPT);
        self::assertIsString($script);
        preg_match_all('/^INSERT INTO `topology` \(([^)]+)\) VALUES \((.+)\);$/m', $script, $inserts, \PREG_SET_ORDER);
        foreach ($inserts as [, $columns, $values]) {
            $row = array_combine(
                array_map(static fn (string $column): string => trim($column, ' `'), explode(',', $columns)),
                array_map(
                    static fn (?string $value): ?string => $value === null || mb_strtoupper(trim($value)) === 'NULL' ? null : trim($value),
                    str_getcsv($values, ',', "'", ''),
                ),
            );
            if (($row['topology_page'] ?? null) === (string) $page) {
                return $row;
            }
        }

        self::fail("the fresh install inserts no topology page {$page}");
    }

    /**
     * A closure the upgrade script declares, over the test's configuration database. Running the whole script would
     * also commit the test's transaction and run its other steps.
     */
    private function declaredClosure(string $name): \Closure
    {
        $script = (string) file_get_contents(self::UPGRADE_SCRIPT);
        $tokens = \PhpToken::tokenize($script);
        $source = null;
        $depth = 0;
        foreach ($tokens as $index => $token) {
            if ($source === null) {
                if ($token->is(\T_VARIABLE) && $token->text === '$' . $name && $this->nextMeaningful($tokens, $index)?->text === '=') {
                    $source = '';
                }

                continue;
            }

            $source .= $token->text;
            if ($token->text === '{' || $token->is([\T_CURLY_OPEN, \T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
            } elseif ($token->text === '}' && --$depth === 0) {
                break;
            }
        }
        self::assertNotNull($source, "the upgrade script no longer declares \${$name}");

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

        // the source runs as written, with the imports of the script and the variables it captures from it
        preg_match_all('/^use [^;]+;$/m', $script, $imports);
        $declare = eval(implode("\n", $imports[0]) . "\nreturn static fn (\$pearDB, \$errorMessage, \$version): \\Closure => " . ltrim($source, " \t\n=") . ';');
        self::assertInstanceOf(\Closure::class, $declare);
        $closure = $declare($pearDB, '', 'test');
        self::assertInstanceOf(\Closure::class, $closure);

        return $closure;
    }

    /**
     * @param list<\PhpToken> $tokens
     */
    private function nextMeaningful(array $tokens, int $index): ?\PhpToken
    {
        for ($next = $index + 1; isset($tokens[$next]); $next++) {
            if (! $tokens[$next]->isIgnorable()) {
                return $tokens[$next];
            }
        }

        return null;
    }
}
