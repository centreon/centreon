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

namespace Tests\App\Monitoring\Infrastructure\Upgrade;

use Adaptation\Database\Connection\Adapter\Dbal\DbalConnectionAdapter;
use Adaptation\Database\Connection\Model\ConnectionConfig;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The upgrade step that serves the legacy Comments and Downtimes menus with their React pages, run as the upgrade
 * script declares and calls it, against the configuration database.
 */
final class SwitchPagesToReactUpgradeTest extends KernelTestCase
{
    private const UPGRADE_SCRIPT = __DIR__ . '/../../../../../../www/install/php/Update-next.php';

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
    public static function provideLegacyPages(): iterable
    {
        // the rows as the releases before the rewrite installed them, with a stale option to clear
        yield 'downtimes' => [21001, '/monitoring/downtimes', './include/monitoring/downtime/downtime.php', '&o=vd'];

        yield 'comments' => [21002, '/monitoring/comments', './include/monitoring/comments/comments.php', '&o=vc'];
    }

    #[DataProvider('provideLegacyPages')]
    public function testALegacyMenuIsServedByItsReactPageAndASecondRunChangesNothing(int $page, string $reactUrl, string $legacyUrl, string $legacyOptions): void
    {
        $this->connection->update(
            'topology',
            ['topology_url' => $legacyUrl, 'topology_url_opt' => $legacyOptions, 'is_react' => '0', 'topology_show' => '1'],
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
            [...$before, 'topology_url' => $reactUrl, 'topology_url_opt' => null, 'is_react' => '1'],
            $switched,
        );

        $switchPageToReact($calledPage, $calledUrl, $label);

        self::assertSame($switched, $this->menu($page));
    }

    public function testAMissingMenuIsLeftMissing(): void
    {
        $this->connection->delete('topology', ['topology_page' => 21001]);
        [$calledPage, $calledUrl, $label] = $this->callOf(21001);

        $this->switchPageToReact()($calledPage, $calledUrl, $label);

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM topology WHERE topology_page = 21001'));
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
