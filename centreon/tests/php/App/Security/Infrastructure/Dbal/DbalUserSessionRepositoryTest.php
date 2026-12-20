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

use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Model\Session\UserSession;
use App\Security\Infrastructure\Dbal\DbalUserSessionRepository;
use App\Security\Infrastructure\Dbal\SessionUserTransformer;
use App\Security\Infrastructure\Dbal\UserSessionTransformer;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Security\Infrastructure\WebSessionFixtures;

final class DbalUserSessionRepositoryTest extends KernelTestCase
{
    use WebSessionFixtures;

    private DbalUserSessionRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        $this->connection->executeStatement('DELETE FROM session');

        $this->repository = new DbalUserSessionRepository(
            $this->connection,
            new UserSessionTransformer(new SessionUserTransformer()),
            isCloudPlatform: false,
        );
    }

    public function testItFindsEverySessionByUserNameThenAdministratorsLast(): void
    {
        $zoeId = $this->createContact('zoe');
        $adminId = $this->createContact('anna', admin: true);
        $annaId = $this->createContact('anna');
        $this->createWebSession($zoeId, ipAddress: '192.0.2.1');
        $this->createWebSession($adminId, ipAddress: '192.0.2.2');
        $this->createWebSession($annaId, ipAddress: '192.0.2.3');
        $this->createWebSession($zoeId, ipAddress: '192.0.2.4');

        $sessions = $this->repository->findAll()->toArray();

        self::assertSame(
            [[$annaId, '192.0.2.3'], [$adminId, '192.0.2.2'], [$zoeId, '192.0.2.1'], [$zoeId, '192.0.2.4']],
            array_map(static fn (UserSession $session): array => [$session->user->id->value, $session->ipAddress], $sessions),
        );
    }

    public function testItReadsTheSessionItsUserAndItsPage(): void
    {
        $page = $this->connection->fetchAssociative(
            "SELECT topology_page, topology_name, topology_url_opt FROM topology WHERE is_react = '0' AND topology_url_opt IS NOT NULL ORDER BY topology_page LIMIT 1",
        );
        self::assertIsArray($page, 'no such page in the fixtures');
        $userId = $this->createContact('ldap-reader', admin: true, authType: 'ldap', ldapLastSync: 1_690_000_000);
        $this->createWebSession($userId, currentPage: $this->pageOf($page), ipAddress: '2001:db8::1', lastReload: 1_700_000_000);

        $session = $this->repository->findAll()->toArray()[0];

        self::assertSame('2001:db8::1', $session->ipAddress);
        self::assertSame(1_700_000_000, $session->lastRequest?->getTimestamp());
        self::assertSame('ldap-reader', $session->user->name);
        self::assertTrue($session->user->isAdmin);
        self::assertTrue($session->user->isEnabled);
        self::assertTrue($session->user->isLdap);
        self::assertSame(1_690_000_000, $session->user->lastLdapSynchronization?->getTimestamp());
        self::assertNotNull($session->position);
        self::assertSame($this->pageOf($page), $session->position->page);
        self::assertSame($page['topology_name'], $session->position->name);
        self::assertSame($page['topology_url_opt'], $session->position->urlOptions);
        self::assertNull($session->position->reactUrl);
    }

    public function testItReadsTheRouteOfAReactPage(): void
    {
        $page = $this->connection->fetchAssociative(
            "SELECT topology_page, topology_url FROM topology WHERE is_react = '1' AND topology_page IS NOT NULL ORDER BY topology_page LIMIT 1",
        );
        self::assertIsArray($page, 'no such page in the fixtures');
        $this->createWebSession($this->createContact('react-user'), currentPage: $this->pageOf($page));

        $session = $this->repository->findAll()->toArray()[0];

        self::assertSame($page['topology_url'], $session->position?->reactUrl);
    }

    public function testItLeavesTheUnknownOut(): void
    {
        $userId = $this->createContact('quiet-user');
        $this->createWebSession($userId, currentPage: 99_999, lastReload: null);
        $this->createWebSession($userId, currentPage: null);

        [$unknownPage, $noPage] = $this->repository->findAll()->toArray();

        self::assertNull($unknownPage->position);
        self::assertNull($unknownPage->lastRequest);
        self::assertNull($noPage->position);
        self::assertFalse($unknownPage->user->isLdap);
        self::assertNull($unknownPage->user->lastLdapSynchronization);
    }

    public function testOnACloudPlatformItTellsTheSessionsOfTheCloudAdministrators(): void
    {
        $repository = new DbalUserSessionRepository(
            $this->connection,
            new UserSessionTransformer(new SessionUserTransformer()),
            isCloudPlatform: true,
        );
        $cloudAdminId = $this->createContact('a-cloud-admin');
        $this->makeCloudAdmin($cloudAdminId, throughContactGroup: true);
        $this->createWebSession($cloudAdminId);
        $this->createWebSession($this->createContact('b-tenant-user'));

        [$cloudAdminSession, $userSession] = $repository->findAll()->toArray();

        self::assertTrue($cloudAdminSession->user->isCloudAdmin);
        self::assertFalse($userSession->user->isCloudAdmin);
        // off a Cloud platform, the same membership makes nobody a Cloud administrator
        self::assertFalse($this->repository->findAll()->toArray()[0]->user->isCloudAdmin);
    }

    public function testItKeepsTheSessionsOfADisabledUser(): void
    {
        $userId = $this->createContact('disabled-user', enabled: false);
        $this->createWebSession($userId);

        $sessions = $this->repository->findAll()->toArray();

        self::assertCount(1, $sessions);
        self::assertFalse($sessions[0]->user->isEnabled);
    }

    public function testItIgnoresASessionLeftByADeletedUser(): void
    {
        $this->connection->insert('session', ['session_id' => 'orphan', 'user_id' => null, 'last_reload' => 1]);

        self::assertCount(0, $this->repository->findAll());
    }

    public function testItDeletesEverySessionOfTheUserAndTheirTokens(): void
    {
        $userId = $this->createContact('kicked');
        $sessionId = $this->createWebSession($userId);
        $refreshedSessionId = $this->createWebSession($userId, withRefreshToken: true);
        $refreshTokenId = $this->connection->fetchOne(
            'SELECT provider_token_refresh_id FROM security_authentication_tokens WHERE token = :token',
            ['token' => $refreshedSessionId],
        );
        $apiToken = $this->createApiToken($userId);
        $otherId = $this->createContact('bystander');
        $otherSessionId = $this->createWebSession($otherId);

        self::assertSame(2, $this->repository->deleteByUser(new UserId($userId)));

        self::assertSame(0, $this->sessionCount($userId));
        foreach ([$sessionId, $refreshedSessionId] as $deletedSessionId) {
            self::assertFalse($this->isAuthenticationToken($deletedSessionId));
            self::assertFalse($this->isSecurityToken($deletedSessionId));
        }
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM security_token WHERE id = :id', ['id' => $refreshTokenId]));
        self::assertTrue($this->isAuthenticationToken($apiToken));
        self::assertTrue($this->isSecurityToken($apiToken));
        self::assertSame(1, $this->sessionCount($otherId));
        self::assertTrue($this->isAuthenticationToken($otherSessionId));
    }

    public function testItDeletesASessionWhoseTokenIsAlreadyGone(): void
    {
        $userId = $this->createContact('half-logged-out');
        $sessionId = $this->createWebSession($userId);
        $this->connection->executeStatement(
            'UPDATE security_authentication_tokens SET provider_token_id = NULL WHERE token = :token',
            ['token' => $sessionId],
        );

        $this->repository->deleteByUser(new UserId($userId));

        self::assertSame(0, $this->sessionCount($userId));
        self::assertFalse($this->isAuthenticationToken($sessionId));
    }

    public function testItDeletesASessionWithoutAuthenticationToken(): void
    {
        $userId = $this->createContact('legacy-only-session');
        // as a legacy autologin opens it: no authentication token
        $this->connection->insert('session', ['session_id' => 'tokenless', 'user_id' => $userId, 'last_reload' => 1]);

        self::assertSame(1, $this->repository->deleteByUser(new UserId($userId)));
        self::assertSame(0, $this->sessionCount($userId));
    }

    /**
     * @param array<string, mixed> $page
     */
    private function pageOf(array $page): int
    {
        self::assertIsNumeric($page['topology_page']);

        return (int) $page['topology_page'];
    }
}
