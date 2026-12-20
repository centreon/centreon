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
use Adaptation\Log\LoggerUpgrade;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The upgrade steps of the Sessions menu entry, which serve it with its React page and offer its read-only access,
 * run as the upgrade script declares and calls them, against the configuration database.
 */
final class SwitchSessionsPageToReactUpgradeTest extends KernelTestCase
{
    private const UPGRADE_SCRIPT = __DIR__ . '/../../../../../../www/install/php/Update-next.php';
    private const FRESH_INSTALL_SCRIPT = __DIR__ . '/../../../../../../www/install/insertTopology.sql';
    private const ROUTE_MAP = __DIR__ . '/../../../../../../www/front_src/src/reactRoutes/routeMap.ts';
    private const SESSIONS_PAGE = 504;

    // CentreonACL::ACL_ACCESS_READ_WRITE and ACL_ACCESS_READ_ONLY
    private const READ_WRITE = 1;
    private const READ_ONLY = 2;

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

        // a platform may hide the entry on purpose: it stays hidden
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
        [$calledPage, $calledUrl, $label] = $this->switchCallOf($page);
        $switchPageToReact = $this->declaredClosure('switchPageToReact');

        $switchPageToReact($calledPage, $calledUrl, $label);

        self::assertSame($reactUrl, $calledUrl);
        $switched = $this->menu($page);
        // the same row, so the menu access rights granted on its page still apply, shown or hidden as it was
        self::assertSame(
            [...$before, 'topology_url' => $reactUrl, 'topology_url_opt' => null, 'is_react' => '1'],
            $switched,
        );
        self::assertSame($show, $switched['topology_show']);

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
            ['topology_url' => './include/options/session/connected_user.php', 'is_react' => '0', 'topology_show' => '0', 'readonly' => '1'],
            ['topology_page' => self::SESSIONS_PAGE],
        );
        [$calledPage, $calledUrl, $label] = $this->switchCallOf(self::SESSIONS_PAGE);
        $this->declaredClosure('switchPageToReact')($calledPage, $calledUrl, $label);
        $this->declaredClosure('offerReadOnlyMenuAccess')(...$this->readOnlyCallOf(self::SESSIONS_PAGE));
        $switched = $this->menu(self::SESSIONS_PAGE);

        $installed = $this->freshInstallRow(self::SESSIONS_PAGE);

        self::assertSame($switched['topology_name'], $installed['topology_name']);
        self::assertSame($switched['topology_url'], $installed['topology_url']);
        self::assertNull($installed['topology_url_opt'] ?? null);
        self::assertSame($switched['is_react'], $installed['is_react']);
        // shown on a fresh install; an upgrade keeps whatever the platform chose
        self::assertSame('1', $installed['topology_show']);
        // the menu access form offers No access, Read/Write and Read Only, not a single checkbox
        self::assertSame('0', $installed['readonly']);
        self::assertSame($switched['readonly'], $installed['readonly']);
        self::assertSame(1, preg_match("/administrationSessions:\\s*'([^']+)'/", (string) file_get_contents(self::ROUTE_MAP), $route));
        self::assertSame($route[1], $calledUrl);
    }

    public function testAMissingMenuIsLeftMissingAndTheUpgradeTellsThePageUnreachable(): void
    {
        $this->connection->delete('topology', ['topology_page' => self::SESSIONS_PAGE]);
        [$calledPage, $calledUrl, $label] = $this->switchCallOf(self::SESSIONS_PAGE);
        $logFile = LoggerUpgrade::logFile();
        clearstatcache(true, $logFile);
        $logged = is_file($logFile) ? (int) filesize($logFile) : 0;

        $this->declaredClosure('switchPageToReact')($calledPage, $calledUrl, $label);
        $this->declaredClosure('offerReadOnlyMenuAccess')(...$this->readOnlyCallOf(self::SESSIONS_PAGE));

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM topology WHERE topology_page = 504'));
        // the upgrade goes on, and warns
        $log = (string) file_get_contents($logFile, offset: $logged);
        self::assertStringContainsString("The {$label} menu entry is missing: the {$label} page will not be reachable", $log);
    }

    /**
     * The single checkbox was stored as read-write: its holders keep viewing the page, without gaining the actions.
     */
    public function testTheReadOnlyAccessIsOfferedAndTheGrantsGivenBeforeItTurnReadOnlyOnce(): void
    {
        $this->connection->update('topology', ['readonly' => '1'], ['topology_page' => self::SESSIONS_PAGE]);
        $checkboxGrant = $this->createMenuAccess('checkbox-grant', [self::SESSIONS_PAGE => self::READ_WRITE, 5 => self::READ_WRITE]);
        $readOnlyGrant = $this->createMenuAccess('read-only-grant', [self::SESSIONS_PAGE => self::READ_ONLY]);
        $otherPageGrant = $this->createMenuAccess('other-page-grant', [5 => self::READ_WRITE]);
        $offerReadOnlyMenuAccess = $this->declaredClosure('offerReadOnlyMenuAccess');

        $offerReadOnlyMenuAccess(...$this->readOnlyCallOf(self::SESSIONS_PAGE));

        self::assertSame('0', $this->menu(self::SESSIONS_PAGE)['readonly']);
        self::assertSame(self::READ_ONLY, $this->accessRight($checkboxGrant, self::SESSIONS_PAGE));
        // the parent menu keeps its own right
        self::assertSame(self::READ_WRITE, $this->accessRight($checkboxGrant, 5));
        self::assertSame(self::READ_ONLY, $this->accessRight($readOnlyGrant, self::SESSIONS_PAGE));
        self::assertSame(self::READ_WRITE, $this->accessRight($otherPageGrant, 5));

        // an administrator grants read-write after the upgrade: a second run must keep it
        $this->connection->update(
            'acl_topology_relations',
            ['access_right' => self::READ_WRITE],
            ['acl_topo_id' => $checkboxGrant, 'topology_topology_id' => $this->topologyId(self::SESSIONS_PAGE)],
        );

        $offerReadOnlyMenuAccess(...$this->readOnlyCallOf(self::SESSIONS_PAGE));

        self::assertSame(self::READ_WRITE, $this->accessRight($checkboxGrant, self::SESSIONS_PAGE));
        self::assertSame('0', $this->menu(self::SESSIONS_PAGE)['readonly']);
    }

    /**
     * @return iterable<string, array{\Closure(string, string): string}>
     */
    public static function provideCallsTheUpgradeDoesNotMake(): iterable
    {
        yield 'commented out with //' => [static fn (string $script, string $call): string => str_replace($call, "// {$call}", $script)];

        yield 'commented out with #' => [static fn (string $script, string $call): string => str_replace($call, "# {$call}", $script)];

        yield 'in a block comment' => [static fn (string $script, string $call): string => str_replace($call, "/* {$call} */", $script)];

        yield 'outside the try block' => [
            static fn (string $script, string $call): string => preg_replace('/^try \{$/m', "{$call}\ntry {", str_replace($call, '', $script), 1) ?? '',
        ];
    }

    /**
     * The tests run the steps the upgrade script calls: one it no longer calls must not pass for called.
     *
     * @param \Closure(string, string): string $edit
     */
    #[DataProvider('provideCallsTheUpgradeDoesNotMake')]
    public function testACallTheUpgradeDoesNotMakeIsNotFound(\Closure $edit): void
    {
        $script = (string) file_get_contents(self::UPGRADE_SCRIPT);
        [, $url, $label] = $this->switchCallOf(self::SESSIONS_PAGE);
        $call = '$switchPageToReact(' . self::SESSIONS_PAGE . ", '{$url}', '{$label}');";
        self::assertStringContainsString($call, $script, 'the call is written as the test edits it');
        $edited = $edit($script, $call);
        self::assertNotSame($script, $edited);

        try {
            $this->callOf('switchPageToReact', self::SESSIONS_PAGE, $edited);
        } catch (AssertionFailedError) {
            return;
        }

        self::fail('a call the upgrade script does not make was found');
    }

    /**
     * @param array<int, int> $accessRights the access right by topology page
     *
     * @return int the menu access (acl_topology) id
     */
    private function createMenuAccess(string $name, array $accessRights): int
    {
        $this->connection->insert('acl_topology', ['acl_topo_name' => $name, 'acl_topo_alias' => $name, 'acl_topo_activate' => '1']);
        $aclTopologyId = (int) $this->connection->lastInsertId();
        foreach ($accessRights as $page => $accessRight) {
            $this->connection->insert('acl_topology_relations', [
                'acl_topo_id' => $aclTopologyId,
                'topology_topology_id' => $this->topologyId($page),
                'access_right' => $accessRight,
            ]);
        }

        return $aclTopologyId;
    }

    private function accessRight(int $aclTopologyId, int $page): int
    {
        $accessRight = $this->connection->fetchOne(
            'SELECT access_right FROM acl_topology_relations WHERE acl_topo_id = ? AND topology_topology_id = ?',
            [$aclTopologyId, $this->topologyId($page)],
        );
        self::assertIsNumeric($accessRight, "no access right to the page {$page}");

        return (int) $accessRight;
    }

    private function topologyId(int $page): int
    {
        $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = ?', [$page]);
        self::assertIsNumeric($topologyId, "the topology page {$page} is missing from the fixtures");

        return (int) $topologyId;
    }

    /**
     * @return array<string, mixed>
     */
    private function menu(int $page): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT topology_id, topology_name, topology_parent, topology_url, topology_url_opt, is_react, topology_show, readonly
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
     * The arguments the upgrade script passes to $switchPageToReact for the page.
     *
     * @return array{int, string, string}
     */
    private function switchCallOf(int $page): array
    {
        $arguments = $this->callOf('switchPageToReact', $page);
        self::assertCount(3, $arguments, 'the call to $switchPageToReact takes a page, a URL and a label');
        [, $url, $label] = $arguments;
        self::assertIsString($url);
        self::assertIsString($label);

        return [$page, $url, $label];
    }

    /**
     * The arguments the upgrade script passes to $offerReadOnlyMenuAccess for the page.
     *
     * @return array{int, string}
     */
    private function readOnlyCallOf(int $page): array
    {
        $arguments = $this->callOf('offerReadOnlyMenuAccess', $page);
        self::assertCount(2, $arguments, 'the call to $offerReadOnlyMenuAccess takes a page and a label');
        [, $label] = $arguments;
        self::assertIsString($label);

        return [$page, $label];
    }

    /**
     * The literal arguments of the one call the upgrade script makes to the closure for the page, in the try block
     * that runs its steps. Read from the script's tokens: a call commented out, or made outside the try block, is no
     * call.
     *
     * @return list<int|string>
     */
    private function callOf(string $closure, int $page, ?string $script = null): array
    {
        $tokens = $this->tryBlockTokens($script ?? (string) file_get_contents(self::UPGRADE_SCRIPT));
        $calls = [];
        foreach ($tokens as $index => $token) {
            if (! $token->is(\T_VARIABLE)) {
                continue;
            }
            if ($token->text !== '$' . $closure) {
                continue;
            }
            if (($tokens[$index + 1]->text ?? null) !== '(') {
                continue;
            }
            $arguments = [];
            for ($next = $index + 2; ($tokens[$next]->text ?? ')') !== ')'; $next++) {
                $argument = $tokens[$next];
                if ($argument->text === ',') {
                    continue;
                }
                $arguments[] = match (true) {
                    $argument->is(\T_LNUMBER) => (int) $argument->text,
                    // a single-quoted string: its only escapes are the quote and the backslash
                    $argument->is(\T_CONSTANT_ENCAPSED_STRING) && str_starts_with($argument->text, "'") => str_replace(
                        ["\\'", '\\\\'],
                        ["'", '\\'],
                        mb_substr($argument->text, 1, -1),
                    ),
                    default => self::fail("the call to \${$closure} takes a literal argument only, not {$argument->text}"),
                };
            }
            self::assertSame(';', $tokens[$next + 1]->text ?? null, "the call to \${$closure} is no statement of its own");
            if (($arguments[0] ?? null) === $page) {
                $calls[] = $arguments;
            }
        }
        self::assertCount(1, $calls, "the upgrade script must call \${$closure} once for the page {$page}, in its try block");

        return $calls[0];
    }

    /**
     * The tokens of the try block that runs the steps of the upgrade script, its comments and spaces left out.
     *
     * @return list<\PhpToken>
     */
    private function tryBlockTokens(string $script): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($script),
            static fn (\PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        $depth = 0;
        foreach ($tokens as $index => $token) {
            // the try of the script itself, not one inside a closure it declares
            if ($depth === 0 && $token->is(\T_TRY) && ($tokens[$index + 1]->text ?? null) === '{') {
                return $this->blockAfter($tokens, $index + 1);
            }

            if ($this->opensABlock($token)) {
                $depth++;
            } elseif ($token->text === '}') {
                $depth--;
            }
        }

        self::fail('the upgrade script has no try block running its steps');
    }

    /**
     * @param list<\PhpToken> $tokens
     *
     * @return list<\PhpToken> the tokens between the brace at the index and the brace closing it
     */
    private function blockAfter(array $tokens, int $opening): array
    {
        $block = [];
        $depth = 0;
        for ($index = $opening + 1; isset($tokens[$index]); $index++) {
            $token = $tokens[$index];
            if ($this->opensABlock($token)) {
                $depth++;
            } elseif ($token->text === '}') {
                if ($depth === 0) {
                    return $block;
                }
                $depth--;
            }
            $block[] = $token;
        }

        self::fail('the try block of the upgrade script is not closed');
    }

    private function opensABlock(\PhpToken $token): bool
    {
        return $token->text === '{' || $token->is([\T_CURLY_OPEN, \T_DOLLAR_OPEN_CURLY_BRACES]);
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
