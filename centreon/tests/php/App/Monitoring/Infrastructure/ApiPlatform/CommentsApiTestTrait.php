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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform;

use Doctrine\DBAL\Connection;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Filesystem\Filesystem;
use Webmozart\Assert\Assert;

/**
 * Logs in non-admin users holding the Monitoring > Downtimes > Comments page, and points the engine commands to a
 * temporary centcore directory (needs ApiTestCase).
 */
trait CommentsApiTestTrait
{
    // topology pages whose hierarchy builds ROLE_MONITORING_DOWNTIMES_COMMENTS_R[W] (www/install/insertTopology.sql)
    private const COMMENTS_TOPOLOGY_PAGES = [2, 210, 21002];

    // CentreonACL access rights, see Centreon\Domain\Repository\TopologyRepository
    private const ACL_ACCESS_READ_WRITE = 1;
    private const ACL_ACCESS_READ_ONLY = 2;
    private const COMMENT_HOSTS = 'host_comment';
    private const COMMENT_SERVICES = 'service_comment';

    // the session cookie of the mock session storage the test kernel uses
    private const SESSION_COOKIE_NAME = 'MOCKSESSID';

    /**
     * _CENTREON_VARLIB_ as found in the ENV and SERVER superglobals before useTemporaryVarLibDirectory().
     *
     * @var array{mixed, mixed}|null
     */
    private ?array $previousVarLib = null;

    private ?string $varLibDirectory = null;

    /**
     * Logs in, with an API token, a new non-admin user whose only Access Group holds the Comments page, with the
     * given access right, and the given action rules.
     *
     * @param ?int $accessRight null for no page at all
     * @param list<string> $actions the action rules, e.g. host_comment
     * @param bool $reachApiRealtime the contact's "Reach API Realtime" right, needed by a call with a token
     *
     * @return array{alias: string, contactId: int, accessGroupId: int} the Access Group the ACL cache rows are granted to
     */
    private function loginAsCommentUser(Connection $connection, ?int $accessRight, array $actions = [], bool $reachApiRealtime = true): array
    {
        $alias = 'cmt' . bin2hex(random_bytes(6));
        self::createApiUser($connection, $alias, admin: false);
        $contactId = $connection->fetchOne('SELECT contact_id FROM contact WHERE contact_alias = :alias', ['alias' => $alias]);
        Assert::integerish($contactId);
        $connection->update('contact', ['reach_api_rt' => $reachApiRealtime ? 1 : 0], ['contact_id' => (int) $contactId]);

        $connection->insert('acl_groups', ['acl_group_name' => "group-{$alias}", 'acl_group_alias' => "group-{$alias}", 'acl_group_activate' => '1']);

        $accessGroupId = (int) $connection->lastInsertId();
        $connection->insert('acl_group_contacts_relations', ['acl_group_id' => $accessGroupId, 'contact_contact_id' => (int) $contactId]);

        if ($accessRight !== null) {
            $connection->insert('acl_topology', ['acl_topo_name' => "topology-{$alias}", 'acl_topo_alias' => "topology-{$alias}", 'acl_topo_activate' => '1']);
            $aclTopologyId = (int) $connection->lastInsertId();
            $connection->insert('acl_group_topology_relations', ['acl_group_id' => $accessGroupId, 'acl_topology_id' => $aclTopologyId]);
            foreach (self::COMMENTS_TOPOLOGY_PAGES as $topologyPage) {
                $topologyId = $connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = :page', ['page' => $topologyPage]);
                Assert::integerish($topologyId, "topology_page {$topologyPage} not found in fixtures");
                $connection->insert('acl_topology_relations', [
                    'topology_topology_id' => (int) $topologyId,
                    'acl_topo_id' => $aclTopologyId,
                    'access_right' => $accessRight,
                ]);
            }
        }

        if ($actions !== []) {
            $connection->insert('acl_actions', ['acl_action_name' => "actions-{$alias}", 'acl_action_activate' => '1']);
            $aclActionId = (int) $connection->lastInsertId();
            $connection->insert('acl_group_actions_relations', ['acl_group_id' => $accessGroupId, 'acl_action_id' => $aclActionId]);
            foreach ($actions as $action) {
                $connection->insert('acl_actions_rules', ['acl_action_rule_id' => $aclActionId, 'acl_action_name' => $action]);
            }
        }

        $this->login($alias);

        return ['alias' => $alias, 'contactId' => (int) $contactId, 'accessGroupId' => $accessGroupId];
    }

    /**
     * Swaps the API token of the logged-in user for a web interface session, as the login page opens one: the
     * requests sent with the returned headers are authenticated by the session cookie alone.
     *
     * @return array{Cookie: string} the headers to send
     */
    private function switchToWebSession(Connection $connection, int $contactId): array
    {
        $this->logout();

        $sessionId = bin2hex(random_bytes(16));
        $connection->insert('security_token', ['token' => $sessionId, 'creation_date' => time(), 'expiration_date' => time() + 3600]);
        $connection->insert('security_authentication_tokens', [
            'token' => $sessionId,
            'provider_token_id' => (int) $connection->lastInsertId(),
            'provider_configuration_id' => 1,
            'user_id' => $contactId,
            'is_revoked' => 0,
        ]);
        $connection->insert('session', ['session_id' => $sessionId, 'user_id' => $contactId, 'last_reload' => time(), 'ip_address' => '127.0.0.1']);

        // the session is read from the cookie jar, the authenticator only checks a Cookie header is sent
        self::getClient()?->getCookieJar()->set(new Cookie(self::SESSION_COOKIE_NAME, $sessionId));

        return ['Cookie' => self::SESSION_COOKIE_NAME . '=' . $sessionId];
    }

    /**
     * Points _CENTREON_VARLIB_ to a new temporary directory, read when the engine command sender is built.
     *
     * @param bool $withCentcore false to leave the centcore directory out, so that no command can be sent
     */
    private function useTemporaryVarLibDirectory(bool $withCentcore = true): void
    {
        $this->varLibDirectory = sys_get_temp_dir() . '/comments-api-' . bin2hex(random_bytes(6));
        mkdir($withCentcore ? $this->varLibDirectory . '/centcore' : $this->varLibDirectory, 0o775, true);

        $this->previousVarLib = [$_ENV['_CENTREON_VARLIB_'] ?? null, $_SERVER['_CENTREON_VARLIB_'] ?? null];
        $_ENV['_CENTREON_VARLIB_'] = $_SERVER['_CENTREON_VARLIB_'] = $this->varLibDirectory;
    }

    private function restoreVarLibDirectory(): void
    {
        if ($this->previousVarLib !== null) {
            [$previousEnv, $previousServer] = $this->previousVarLib;
            if ($previousEnv === null) {
                unset($_ENV['_CENTREON_VARLIB_']);
            } else {
                $_ENV['_CENTREON_VARLIB_'] = $previousEnv;
            }
            if ($previousServer === null) {
                unset($_SERVER['_CENTREON_VARLIB_']);
            } else {
                $_SERVER['_CENTREON_VARLIB_'] = $previousServer;
            }
            $this->previousVarLib = null;
        }

        if ($this->varLibDirectory !== null) {
            (new Filesystem())->remove($this->varLibDirectory);
            $this->varLibDirectory = null;
        }
    }

    /**
     * The commands handed to the engines, their timestamps replaced by "<ts>" once checked to be current.
     *
     * @return list<string> one line per command, from every file written
     */
    private function sentCommands(int $notBefore): array
    {
        Assert::string($this->varLibDirectory);
        $lines = [];
        foreach (glob($this->varLibDirectory . '/centcore/*') ?: [] as $file) {
            $content = file_get_contents($file);
            Assert::string($content);
            foreach (explode("\n", rtrim($content, "\n")) as $line) {
                self::assertSame(1, preg_match('/^(EXTERNALCMD:\d+:)\[(\d+)\] (.*)$/', $line, $matches), $line);
                self::assertGreaterThanOrEqual($notBefore, (int) $matches[2]);
                self::assertLessThanOrEqual(time(), (int) $matches[2]);
                $lines[] = "{$matches[1]}[<ts>] {$matches[3]}";
            }
        }

        return $lines;
    }

    /**
     * @return list<string> every entry of the centcore directory, hidden ones included
     */
    private function centcoreEntries(): array
    {
        Assert::string($this->varLibDirectory);
        $entries = scandir($this->varLibDirectory . '/centcore');
        Assert::isArray($entries);

        return array_values(array_diff($entries, ['.', '..']));
    }
}
