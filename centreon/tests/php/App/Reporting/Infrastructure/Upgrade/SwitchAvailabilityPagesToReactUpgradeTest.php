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

namespace Tests\App\Reporting\Infrastructure\Upgrade;

use Adaptation\Database\Connection\Adapter\Dbal\DbalConnectionAdapter;
use Adaptation\Database\Connection\Model\ConnectionConfig;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Webmozart\Assert\Assert;

/**
 * The upgrade steps that serve the menu of Reporting > Availability with its React pages, run as the upgrade script
 * declares and calls them, against the configuration database.
 */
final class SwitchAvailabilityPagesToReactUpgradeTest extends KernelTestCase
{
    private const UPGRADE_SCRIPT = __DIR__ . '/../../../../../../www/install/php/Update-next.php';
    private const TIMELINE_SCRIPT = './include/common/javascript/Timeline/src/main/webapp/api/timeline-api.js';

    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        Assert::isInstanceOf($connection, Connection::class);
        $this->connection = $connection;
    }

    /**
     * @return iterable<string, array{int, string, string|null, string, string}>
     */
    public static function provideLegacyPages(): iterable
    {
        // the rows as the releases before the rewrite installed them, the services one hidden from the menu
        yield 'the menu entry' => [307, '/reporting/availability', null, '1', '1'];

        yield 'hosts' => [30701, '/reporting/availability/hosts', './include/reporting/dashboard/viewHostLog.php', '1', '0'];

        yield 'services' => [30702, '/reporting/availability/services', './include/reporting/dashboard/viewServicesLog.php', '0', '0'];

        yield 'host groups' => [30703, '/reporting/availability/host-groups', './include/reporting/dashboard/viewHostGroupLog.php', '1', '0'];

        yield 'service groups' => [30704, '/reporting/availability/service-groups', './include/reporting/dashboard/viewServicesGroupLog.php', '1', '0'];
    }

    #[DataProvider('provideLegacyPages')]
    public function testANewPlatformIsInstalledWithTheMenuAnUpgradedOneGets(int $page, string $reactUrl, ?string $legacyUrl, string $legacyShown, string $shown): void
    {
        $menu = $this->menu($page);

        self::assertSame(
            [$reactUrl, null, '1', $shown],
            [$menu['topology_url'], $menu['topology_url_opt'], $menu['is_react'], $menu['topology_show']],
        );
    }

    #[DataProvider('provideLegacyPages')]
    public function testALegacyMenuIsServedByItsReactPageAndASecondRunChangesNothing(int $page, string $reactUrl, ?string $legacyUrl, string $legacyShown, string $shown): void
    {
        $this->connection->update(
            'topology',
            ['topology_url' => $legacyUrl, 'topology_url_opt' => '&o=x', 'is_react' => '0', 'topology_show' => $legacyShown],
            ['topology_page' => $page],
        );
        $before = $this->menu($page);
        $arguments = $this->callOf($page);
        $switchPageToReact = $this->closure('$switchPageToReact');

        $switchPageToReact(...$arguments);

        self::assertSame($reactUrl, $arguments[1]);
        $switched = $this->menu($page);
        // the same row, so the menu access rights granted on its page still apply; only the entry above the reports is shown
        self::assertSame([...$before, 'topology_url' => $reactUrl, 'topology_url_opt' => null, 'is_react' => '1', 'topology_show' => $shown], $switched);

        $switchPageToReact(...$arguments);

        self::assertSame($switched, $this->menu($page));
    }

    public function testAMissingMenuIsLeftMissing(): void
    {
        $this->connection->delete('topology', ['topology_page' => 30703]);

        $this->closure('$switchPageToReact')(...$this->callOf(30703));

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM topology WHERE topology_page = 30703'));
    }

    public function testTheTimelineOfTheLegacyPagesIsNoLongerLoaded(): void
    {
        foreach ([3, 307, 30701, 30702, 30703, 30704] as $page) {
            $this->connection->insert('topology_JS', ['id_page' => $page, 'PathName_js' => self::TIMELINE_SCRIPT, 'Init' => 'initTimeline']);
        }
        $removeLegacyPageScripts = $this->closure('$removeLegacyPageScripts');
        $script = (string) file_get_contents(self::UPGRADE_SCRIPT);
        self::assertStringContainsString("\n    \$removeLegacyPageScripts([307, 30701, 30702, 30703, 30704], 'Reporting > Availability');", $script);

        $removeLegacyPageScripts([307, 30701, 30702, 30703, 30704], 'Reporting > Availability');
        $removeLegacyPageScripts([307, 30701, 30702, 30703, 30704], 'Reporting > Availability');

        // the Reporting menu itself keeps its scripts: a module may draw on them
        $pages = $this->connection->fetchFirstColumn(
            'SELECT id_page FROM topology_JS WHERE id_page IN (3, 307, 30701, 30702, 30703, 30704) AND PathName_js = ? GROUP BY id_page',
            [self::TIMELINE_SCRIPT],
        );
        self::assertEquals([3], $pages);
    }

    public function testTheUsersOfAPageTheMenuNoLongerShowsOpenItsEntry(): void
    {
        $pages = [30701 => 307, 30703 => 307, 30704 => 307, 307 => 307, 20301 => 20301];
        foreach (array_keys($pages) as $page) {
            $this->connection->insert('contact', ['contact_name' => "default-{$page}", 'contact_alias' => "default-{$page}", 'default_page' => $page]);
        }
        self::assertStringContainsString(
            "\n    \$moveDefaultPages([30701, 30703, 30704], 307, 'Reporting > Availability');",
            (string) file_get_contents(self::UPGRADE_SCRIPT),
        );

        $this->closure('$moveDefaultPages')([30701, 30703, 30704], 307, 'Reporting > Availability');

        foreach ($pages as $before => $after) {
            self::assertEquals($after, $this->connection->fetchOne('SELECT default_page FROM contact WHERE contact_name = ?', ["default-{$before}"]));
        }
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
     * The arguments the upgrade script passes for the page.
     *
     * @return array{int, string, string, bool}
     */
    private function callOf(int $page): array
    {
        $script = (string) file_get_contents(self::UPGRADE_SCRIPT);
        self::assertSame(
            1,
            preg_match(
                sprintf('/^ {4}\$switchPageToReact\(\s*%d\s*,\s*\'([^\']+)\'\s*,\s*\'([^\']+)\'\s*(?:,\s*(true|false)\s*)?,?\s*\)\s*;/m', $page),
                $script,
                $matches,
            ),
            "the upgrade script does not switch the page {$page}",
        );

        return [$page, $matches[1], $matches[2], ($matches[3] ?? 'true') !== 'false'];
    }

    /**
     * A closure the upgrade script declares, over the test's configuration database. Running the whole script would
     * also commit the test's transaction and run its other steps.
     */
    private function closure(string $variable): \Closure
    {
        $script = (string) file_get_contents(self::UPGRADE_SCRIPT);
        $tokens = \PhpToken::tokenize($script);
        $source = null;
        $depth = 0;
        foreach ($tokens as $index => $token) {
            if ($source === null) {
                if ($token->is(\T_VARIABLE) && $token->text === $variable && $this->nextMeaningful($tokens, $index)?->text === '=') {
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
        self::assertNotNull($source, "the upgrade script no longer declares {$variable}");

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
