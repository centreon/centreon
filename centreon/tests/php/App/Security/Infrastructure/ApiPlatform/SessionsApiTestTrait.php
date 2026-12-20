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

namespace Tests\App\Security\Infrastructure\ApiPlatform;

use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Tests\App\Security\Infrastructure\WebSessionFixtures;

/**
 * Sends requests as the web interface does: authenticated by the session cookie, not by an API token.
 *
 * Requires the using class to extend Tests\App\Shared\ApiTestCase.
 */
trait SessionsApiTestTrait
{
    use WebSessionFixtures;

    // the session cookie of the test environment, see framework.session.storage_factory_id
    private const SESSION_COOKIE = 'MOCKSESSID';
    private const ENDPOINT = '/api/administration/sessions';

    // CentreonACL access rights, see Centreon\Domain\Repository\TopologyRepository
    private const ACL_ACCESS_READ_WRITE = 1;
    private const ACL_ACCESS_READ_ONLY = 2;

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_SESSIONS_R(W)
    private const SESSIONS_TOPOLOGY_PAGES = [5, 504];

    /**
     * Ids the route refuses, and one beyond the integer range: no user has any of them.
     *
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidIds(): iterable
    {
        yield 'zero' => ['0'];

        yield 'negative' => ['-1'];

        yield 'not a number' => ['abc'];

        yield 'leading zero' => ['01'];

        yield 'beyond the integer range' => ['99999999999999999999'];
    }

    /**
     * @param array<string, string> $headers
     */
    private function requestAs(?string $sessionId, string $method, string $url, array $headers = []): ResponseInterface
    {
        $cookieJar = self::getClient()?->getCookieJar();
        self::assertNotNull($cookieJar, 'no client to send the request with');
        $cookieJar->clear();
        if ($sessionId !== null) {
            // the jar fills the request cookies, the header tells SessionAuthenticator a cookie was sent
            $cookieJar->set(new Cookie(self::SESSION_COOKIE, $sessionId));
            $headers['Cookie'] = self::SESSION_COOKIE . '=' . $sessionId;
        }

        return $this->request($method, $url, ['headers' => $headers]);
    }

    private function grantSessionsPage(int $contactId, int $accessRight = self::ACL_ACCESS_READ_ONLY): void
    {
        $this->grantSessionsPages($contactId, array_fill_keys(self::SESSIONS_TOPOLOGY_PAGES, $accessRight));
    }

    /**
     * @param array<int, int> $accessRights the access right to each of the topology pages of the Sessions menu
     */
    private function grantSessionsPages(int $contactId, array $accessRights): void
    {
        $name = "sessions-{$contactId}";
        $this->connection->insert('acl_groups', ['acl_group_name' => $name, 'acl_group_alias' => $name, 'acl_group_activate' => '1']);
        $aclGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $aclGroupId, 'contact_contact_id' => $contactId]);
        $this->connection->insert('acl_topology', ['acl_topo_name' => $name, 'acl_topo_alias' => $name, 'acl_topo_activate' => '1']);

        $aclTopologyId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $aclGroupId, 'acl_topology_id' => $aclTopologyId]);
        foreach ($accessRights as $page => $accessRight) {
            $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = :page', ['page' => $page]);
            self::assertIsNumeric($topologyId, "the topology page {$page} is missing from the fixtures");
            $this->connection->insert('acl_topology_relations', [
                'topology_topology_id' => (int) $topologyId,
                'acl_topo_id' => $aclTopologyId,
                'access_right' => $accessRight,
            ]);
        }
    }

    private function enableLdapAuthentication(bool $isEnabled): void
    {
        $this->connection->executeStatement("DELETE FROM options WHERE `key` = 'ldap_auth_enable'");
        $this->connection->insert('options', ['`key`' => 'ldap_auth_enable', 'value' => $isEnabled ? '1' : '0']);
    }

    /**
     * Records what the authentication channel logs: call it before the first request of the test, as the client
     * reboots the kernel before the next ones.
     */
    private function captureAuthenticationLog(): TestHandler
    {
        $logger = self::getContainer()->get('monolog.logger.authentication');
        self::assertInstanceOf(Logger::class, $logger);
        $handler = new TestHandler();
        $logger->pushHandler($handler);

        return $handler;
    }

    /**
     * Makes the authentication channel fail on every record, as a full disk or a log file it may not write does: call
     * it before the first request of the test.
     */
    private function breakAuthenticationLog(): void
    {
        $logger = self::getContainer()->get('monolog.logger.authentication');
        self::assertInstanceOf(Logger::class, $logger);
        $logger->pushHandler(new class () extends AbstractProcessingHandler {
            protected function write(LogRecord $record): void
            {
                throw new \RuntimeException('The authentication log cannot be written');
            }
        });
    }

    /**
     * Records what the default channel logs: call it before the first request of the test.
     */
    private function captureApplicationLog(): TestHandler
    {
        $logger = self::getContainer()->get('logger');
        self::assertInstanceOf(Logger::class, $logger);
        $handler = new TestHandler();
        $logger->pushHandler($handler);

        return $handler;
    }

    /**
     * @return list<array<array-key, mixed>> the context of every record of the level, its exception left out
     */
    private function contextsAt(TestHandler $handler, Level $level): array
    {
        return array_values(array_map(
            static fn (LogRecord $record): array => array_diff_key($record->context, ['exception' => true]),
            array_filter($handler->getRecords(), static fn (LogRecord $record): bool => $record->level === $level),
        ));
    }

    /**
     * @return list<array<array-key, mixed>> the context of every notice
     */
    private function notices(TestHandler $handler): array
    {
        return array_values(array_map(
            static fn (LogRecord $record): array => $record->context,
            array_filter($handler->getRecords(), static fn (LogRecord $record): bool => $record->level === Level::Notice),
        ));
    }

    /**
     * @return list<array<array-key, mixed>> the context of every warning, as the refused attempts are audited
     */
    private function warnings(TestHandler $handler): array
    {
        return $this->contextsAt($handler, Level::Warning);
    }

    private function closeSessionsUrl(int $contactId): string
    {
        return self::ENDPOINT . "/users/{$contactId}";
    }

    private function ldapSynchronizationUrl(int $contactId): string
    {
        return self::ENDPOINT . "/users/{$contactId}/ldap_synchronization";
    }
}
