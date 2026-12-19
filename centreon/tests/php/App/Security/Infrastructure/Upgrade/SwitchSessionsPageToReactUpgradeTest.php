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

namespace Tests\App\Security\Infrastructure\Upgrade;

use Adaptation\Database\Connection\Adapter\Dbal\DbalConnectionAdapter;
use Adaptation\Database\Connection\Model\ConnectionConfig;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The upgrade step that serves the Sessions menu entry with its React page, run as the upgrade script declares and
 * calls it, against the configuration database.
 */
final class SwitchSessionsPageToReactUpgradeTest extends KernelTestCase
{
    private const UPGRADE_SCRIPT = __DIR__ . '/../../../../../../www/install/php/Update-next.php';
    private const FRESH_INSTALL_SCRIPT = __DIR__ . '/../../../../../../www/install/insertTopology.sql';
    private const ROUTE_MAP = __DIR__ . '/../../../../../../www/front_src/src/reactRoutes/routeMap.ts';

    private Connection $connection;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
    }

    /**
     * @return iterable<string, array{int, string, string, string, string}>
     */
    public static function provideLegacyPages(): iterable
    {
        // the row before the switch, given URL options for the switch to clear
        yield 'sessions' => [504, '/administration/sessions', './include/options/session/connected_user.php', '&o=k', '1'];

        yield 'sessions hidden from the menu' => [504, '/administration/sessions', './include/options/session/connected_user.php', '&o=k', '0'];
    }

    #[DataProvider('provideLegacyPages')]
    public function testALegacyMenuIsServedByItsReactPageAndASecondRunChangesNothing(
        int $page,
        string $reactUrl,
        string $legacyUrl,
        string $legacyOptions,
        string $show,
    ): void {
        $this->connection->update(
            'topology',
            ['topology_url' => $legacyUrl, 'topology_url_opt' => $legacyOptions, 'is_react' => '0', 'topology_show' => $show],
            ['topology_page' => $page],
        );
        $before = $this->menu($page);
        [$calledPage, $calledUrl, $label] = $this->callOf($page);
        $switchPageToReact = $this->switchPageToReact();

        $switchPageToReact($calledPage, $calledUrl, $label);

        self::assertSame($reactUrl, $calledUrl);
        $switched = $this->menu($page);
        // the same row, so the menu access rights granted on its page still apply
        self::assertSame(
            [...$before, 'topology_url' => $reactUrl, 'topology_url_opt' => null, 'is_react' => '1', 'topology_show' => '1'],
            $switched,
        );

        $switchPageToReact($calledPage, $calledUrl, $label);

        self::assertSame($switched, $this->menu($page));
    }

    /**
     * A fresh install must give the menu the row an upgrade switches it to, at the URL the React app routes.
     */
    public function testAFreshInstallServesTheMenuAsTheUpgradeSwitchesIt(): void
    {
        $this->connection->update(
            'topology',
            ['topology_url' => './include/options/session/connected_user.php', 'is_react' => '0', 'topology_show' => '0'],
            ['topology_page' => 504],
        );
        [$calledPage, $calledUrl, $label] = $this->callOf(504);
        $this->switchPageToReact()($calledPage, $calledUrl, $label);
        $switched = $this->menu(504);

        $installed = $this->freshInstallRow(504);

        self::assertSame($switched['topology_name'], $installed['topology_name']);
        self::assertSame($switched['topology_url'], $installed['topology_url']);
        self::assertNull($installed['topology_url_opt'] ?? null);
        self::assertSame($switched['is_react'], $installed['is_react']);
        self::assertSame($switched['topology_show'], $installed['topology_show']);
        self::assertSame(1, preg_match("/administrationSessions:\\s*'([^']+)'/", (string) file_get_contents(self::ROUTE_MAP), $route));
        self::assertSame($route[1], $calledUrl);
    }

    public function testAMissingMenuIsLeftMissing(): void
    {
        $this->connection->delete('topology', ['topology_page' => 504]);
        [$calledPage, $calledUrl, $label] = $this->callOf(504);

        $this->switchPageToReact()($calledPage, $calledUrl, $label);

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM topology WHERE topology_page = 504'));
    }

    /**
     * @return array<string, mixed>
     */
    private function menu(int $page): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT topology_id, topology_name, topology_parent, topology_url, topology_url_opt, is_react, topology_show
             FROM topology WHERE topology_page = ?',
            [$page],
        );
        self::assertCount(1, $rows, "the topology page {$page} is missing from the fixtures");

        return $rows[0];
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
     * The arguments the upgrade script passes for the page.
     *
     * @return array{int, string, string}
     */
    private function callOf(int $page): array
    {
        $script = file_get_contents(self::UPGRADE_SCRIPT);
        self::assertIsString($script);
        self::assertSame(
            1,
            // however the call is laid out, a trailing comma included
            preg_match(sprintf('/\$switchPageToReact\(\s*%d\s*,\s*\'([^\']+)\'\s*,\s*\'([^\']+)\'\s*,?\s*\)\s*;/', $page), $script, $matches),
            "the upgrade script does not switch the page {$page}",
        );

        return [$page, $matches[1], $matches[2]];
    }

    /**
     * The closure the upgrade script declares, over the test's configuration database. Running the whole script
     * would also commit the test's transaction and run its other steps.
     *
     * @return \Closure(int, string, string): void
     */
    private function switchPageToReact(): \Closure
    {
        $script = (string) file_get_contents(self::UPGRADE_SCRIPT);
        $tokens = \PhpToken::tokenize($script);
        $source = null;
        $depth = 0;
        foreach ($tokens as $index => $token) {
            if ($source === null) {
                if ($token->is(\T_VARIABLE) && $token->text === '$switchPageToReact' && $this->nextMeaningful($tokens, $index)?->text === '=') {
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
        self::assertNotNull($source, 'the upgrade script no longer declares $switchPageToReact');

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

        /** @var \Closure(int, string, string): void $closure */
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
