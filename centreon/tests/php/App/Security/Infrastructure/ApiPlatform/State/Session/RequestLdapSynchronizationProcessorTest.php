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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\Session;

use App\Security\Application\Command\RequestLdapSynchronizationCommand;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Exception\LdapAuthenticationDisabledException;
use App\Security\Domain\Exception\NotAnLdapUserException;
use App\Security\Domain\Exception\OwnSessionsException;
use App\Security\Domain\Repository\SessionUserRepository;
use App\Security\Infrastructure\ApiPlatform\State\Session\RequestLdapSynchronizationProcessor;
use App\Security\Infrastructure\ApiPlatform\State\Session\SessionActionAudit;
use App\Shared\Application\Command\CommandBus;
use Doctrine\DBAL\Connection;
use Monolog\Level;
use Symfony\Bundle\SecurityBundle\Security;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Security\Infrastructure\ApiPlatform\SessionsApiTestTrait;
use Tests\App\Shared\ApiTestCase;
use Tests\App\Shared\Double\CommandBusSpy;

final class RequestLdapSynchronizationProcessorTest extends ApiTestCase
{
    use SessionsApiTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        $this->enableLdapAuthentication(true);
    }

    public function testItFlagsTheLdapUserAndEndsTheirSessions(): void
    {
        $adminSession = $this->createWebSession($this->createContact('ldap-admin', admin: true));
        $ldapId = $this->createContact('ldap-user', authType: 'ldap', ldapLastSync: 1_690_000_000);
        $ldapSession = $this->createWebSession($ldapId);
        $secondLdapSession = $this->createWebSession($ldapId, withRefreshToken: true);
        $otherId = $this->createContact('other-ldap-user', authType: 'ldap');
        $this->createWebSession($otherId);

        $this->requestAs($adminSession, 'POST', $this->ldapSynchronizationUrl($ldapId));

        self::assertResponseStatusCodeSame(204);
        self::assertSame('1', $this->requiredSync($ldapId));
        self::assertSame(0, $this->sessionCount($ldapId));
        foreach ([$ldapSession, $secondLdapSession] as $sessionId) {
            self::assertFalse($this->isAuthenticationToken($sessionId));
            self::assertFalse($this->isSecurityToken($sessionId));
        }
        self::assertSame('0', $this->requiredSync($otherId));
        self::assertSame(1, $this->sessionCount($otherId));
    }

    public function testItLogsTheRequestWithIdsOnly(): void
    {
        $adminId = $this->createContact('logging-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $ldapId = $this->createContact('logged-ldap-user', authType: 'ldap');
        $this->createWebSession($ldapId);
        $log = $this->captureAuthenticationLog();

        $this->requestAs($adminSession, 'POST', $this->ldapSynchronizationUrl($ldapId));

        self::assertResponseStatusCodeSame(204);
        self::assertSame(
            [['actor_id' => $adminId, 'user_id' => $ldapId, 'ended_sessions' => 1]],
            $this->notices($log),
        );
        self::assertStringNotContainsString('logged-ldap-user', json_encode($log->getRecords(), \JSON_THROW_ON_ERROR));
    }

    public function testItTellsTheRequestDoneWhenItsAuditRecordIsLost(): void
    {
        $adminId = $this->createContact('unaudited-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $ldapId = $this->createContact('unaudited-ldap-user', authType: 'ldap');
        $this->createWebSession($ldapId);
        $this->breakAuthenticationLog();
        $log = $this->captureApplicationLog();

        $this->requestAs($adminSession, 'POST', $this->ldapSynchronizationUrl($ldapId));

        // the request is committed: the response tells it, the default channel tells the record lost
        self::assertResponseStatusCodeSame(204);
        self::assertSame('1', $this->requiredSync($ldapId));
        self::assertSame(0, $this->sessionCount($ldapId));
        self::assertSame(
            [['actor_id' => $adminId, 'user_id' => $ldapId, 'ended_sessions' => 1]],
            $this->contextsAt($log, Level::Critical),
        );
        self::assertTrue($log->hasCriticalThatContains('Action committed, audit record lost'));
    }

    public function testAnAdministratorCannotRequestTheirOwnSynchronization(): void
    {
        $adminId = $this->createContact('ldap-self-admin', admin: true, authType: 'ldap');
        $adminSession = $this->createWebSession($adminId);

        $this->requestAs($adminSession, 'POST', $this->ldapSynchronizationUrl($adminId));

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to request an LDAP synchronization of this user']);
        self::assertSame('0', $this->requiredSync($adminId));
        self::assertSame(1, $this->sessionCount($adminId));
    }

    public function testItRefusesWhenLdapAuthenticationIsDisabled(): void
    {
        $this->enableLdapAuthentication(false);
        $adminId = $this->createContact('ldap-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $ldapId = $this->createContact('ldap-user', authType: 'ldap');
        $this->createWebSession($ldapId);
        $log = $this->captureAuthenticationLog();

        $this->requestAs($adminSession, 'POST', $this->ldapSynchronizationUrl($ldapId));

        // as the listing tells it: the voter refuses the action on every user
        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to request an LDAP synchronization of this user']);
        self::assertSame('0', $this->requiredSync($ldapId));
        self::assertSame(1, $this->sessionCount($ldapId));
        // nothing was done: the audit log tells the attempt
        self::assertSame([], $this->notices($log));
        self::assertSame(
            [['actor_id' => $adminId, 'user_id' => $ldapId, 'action' => 'sessions_request_ldap_synchronization', 'refusal' => 'ldap_authentication_disabled']],
            $this->warnings($log),
        );
    }

    /**
     * @return iterable<string, array{\Closure(int): \Throwable, string}>
     */
    public static function provideHandlerRefusals(): iterable
    {
        yield 'their own sessions' => [static fn (int $userId): \Throwable => new OwnSessionsException(new UserId($userId)), 'own_sessions'];

        yield 'a user who does not log in through LDAP' => [static fn (int $userId): \Throwable => new NotAnLdapUserException(new UserId($userId)), 'not_an_ldap_user'];

        yield 'LDAP authentication disabled since' => [
            static fn (int $userId): \Throwable => new LdapAuthenticationDisabledException(new UserId($userId)),
            'ldap_authentication_disabled',
        ];
    }

    /**
     * @param \Closure(int): \Throwable $refusal
     */
    #[DataProvider('provideHandlerRefusals')]
    public function testItAuditsARequestTheHandlerRefuses(\Closure $refusal, string $reason): void
    {
        $adminId = $this->createContact('raced-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $ldapId = $this->createContact('raced-ldap-user', authType: 'ldap');
        $this->createWebSession($ldapId);
        $bus = new CommandBusSpy();
        $bus->exception = $refusal($ldapId);
        $this->replaceCommandBus($bus);
        $log = $this->captureAuthenticationLog();

        $this->requestAs($adminSession, 'POST', $this->ldapSynchronizationUrl($ldapId));

        // as when a check of the voter no longer holds once the handler runs
        self::assertResponseStatusCodeSame(409);
        self::assertSame(
            [['actor_id' => $adminId, 'user_id' => $ldapId, 'action' => 'sessions_request_ldap_synchronization', 'refusal' => $reason]],
            $this->warnings($log),
        );
        self::assertSame([], $this->notices($log));
    }

    public function testItGivesTheCommandTheAuthenticatedUserAsTheActor(): void
    {
        $editorId = $this->createContact('acting-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);
        $editorSession = $this->createWebSession($editorId);
        $ldapId = $this->createContact('acted-on-ldap-user', authType: 'ldap');
        $bus = new CommandBusSpy();
        $bus->result = 0;
        $this->replaceCommandBus($bus);

        $this->requestAs($editorSession, 'POST', $this->ldapSynchronizationUrl($ldapId));

        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $bus->executed);
        $command = $bus->executed[0];
        self::assertInstanceOf(RequestLdapSynchronizationCommand::class, $command);
        self::assertSame($editorId, $command->actor->userId->value);
        self::assertSame($ldapId, $command->userId->value);
    }

    public function testItRefusesAnonymousRequests(): void
    {
        $ldapId = $this->createContact('ldap-user', authType: 'ldap');
        $this->createWebSession($ldapId);

        $this->requestAs(null, 'POST', $this->ldapSynchronizationUrl($ldapId));

        self::assertResponseStatusCodeSame(401);
        self::assertSame('0', $this->requiredSync($ldapId));
        self::assertSame(1, $this->sessionCount($ldapId));
    }

    public function testAUserWithThePageInReadAndWriteModeCannotRequestTheirOwnSynchronization(): void
    {
        $editorId = $this->createContact('ldap-sessions-editor', authType: 'ldap');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);

        $this->requestAs($this->createWebSession($editorId), 'POST', $this->ldapSynchronizationUrl($editorId));

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to request an LDAP synchronization of this user']);
        self::assertSame('0', $this->requiredSync($editorId));
        self::assertSame(1, $this->sessionCount($editorId));
    }

    public function testItRefusesAUserWhoDoesNotLogInThroughLdap(): void
    {
        $adminId = $this->createContact('ldap-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $localId = $this->createContact('local-user');
        $this->createWebSession($localId);
        $log = $this->captureAuthenticationLog();

        $this->requestAs($adminSession, 'POST', $this->ldapSynchronizationUrl($localId));

        // as the listing tells it: the voter refuses the action on that user
        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to request an LDAP synchronization of this user']);
        self::assertSame('0', $this->requiredSync($localId));
        self::assertSame(1, $this->sessionCount($localId));
        self::assertSame(
            [['actor_id' => $adminId, 'user_id' => $localId, 'action' => 'sessions_request_ldap_synchronization', 'refusal' => 'not_an_ldap_user']],
            $this->warnings($log),
        );
    }

    public function testItAnswersNotFoundForAnUnknownUser(): void
    {
        $adminSession = $this->createWebSession($this->createContact('ldap-admin', admin: true));
        $unknownId = $this->unknownContactId();

        $this->requestAs($adminSession, 'POST', $this->ldapSynchronizationUrl($unknownId));

        self::assertResponseStatusCodeSame(404);
    }

    public function testAUserWithThePageInReadAndWriteModeRequestsTheSynchronization(): void
    {
        $editorId = $this->createContact('sessions-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);
        $ldapId = $this->createContact('ldap-user', authType: 'ldap');
        $this->createWebSession($ldapId);

        $this->requestAs($this->createWebSession($editorId), 'POST', $this->ldapSynchronizationUrl($ldapId));

        self::assertResponseStatusCodeSame(204);
        self::assertSame('1', $this->requiredSync($ldapId));
        self::assertSame(0, $this->sessionCount($ldapId));
    }

    public function testAUserWithThePageInReadAndWriteModeCannotSynchronizeAnAdministrator(): void
    {
        $editorId = $this->createContact('sessions-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);
        $adminId = $this->createContact('ldap-admin-user', admin: true, authType: 'ldap');
        $this->createWebSession($adminId);

        $this->requestAs($this->createWebSession($editorId), 'POST', $this->ldapSynchronizationUrl($adminId));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('0', $this->requiredSync($adminId));
        self::assertSame(1, $this->sessionCount($adminId));
    }

    #[DataProvider('provideInvalidIds')]
    public function testItAnswersNotFoundForAnInvalidId(string $id): void
    {
        $adminSession = $this->createWebSession($this->createContact('strict-admin', admin: true));

        $this->requestAs($adminSession, 'POST', self::ENDPOINT . "/users/{$id}/ldap_synchronization");

        self::assertResponseStatusCodeSame(404);
    }

    public function testItRefusesAUserWithThePageInReadOnlyMode(): void
    {
        $readerId = $this->createContact('sessions-reader');
        $this->grantSessionsPage($readerId, self::ACL_ACCESS_READ_ONLY);
        $ldapId = $this->createContact('ldap-user', authType: 'ldap');
        $this->createWebSession($ldapId);

        $this->requestAs($this->createWebSession($readerId), 'POST', $this->ldapSynchronizationUrl($ldapId));

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to request an LDAP synchronization']);
        self::assertSame('0', $this->requiredSync($ldapId));
        self::assertSame(1, $this->sessionCount($ldapId));
    }

    public function testItRefusesAUserWithoutThePage(): void
    {
        $ldapId = $this->createContact('ldap-user', authType: 'ldap');
        $this->createWebSession($ldapId);

        $this->requestAs($this->createWebSession($this->createContact('stranger')), 'POST', $this->ldapSynchronizationUrl($ldapId));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('0', $this->requiredSync($ldapId));
        self::assertSame(1, $this->sessionCount($ldapId));
    }

    public function testItRefusesAReadOnlyUserBeforeTellingWhetherTheUserExists(): void
    {
        $readerId = $this->createContact('probing-reader');
        $this->grantSessionsPage($readerId, self::ACL_ACCESS_READ_ONLY);

        $this->requestAs($this->createWebSession($readerId), 'POST', $this->ldapSynchronizationUrl($this->unknownContactId()));

        self::assertResponseStatusCodeSame(403);
    }

    public function testItAnswersNotFoundToAUserInReadAndWriteModeForAnUnknownUser(): void
    {
        $editorId = $this->createContact('probing-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);

        $this->requestAs($this->createWebSession($editorId), 'POST', $this->ldapSynchronizationUrl($this->unknownContactId()));

        self::assertResponseStatusCodeSame(404);
    }

    public function testItRefusesAnApiTokenEvenOfAnAdministrator(): void
    {
        $this->createApiUser($this->connection, 'token-admin', admin: true);
        $this->login('token-admin');
        $ldapId = $this->createContact('ldap-user', authType: 'ldap');

        $this->request('POST', $this->ldapSynchronizationUrl($ldapId));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('0', $this->requiredSync($ldapId));
    }

    private function requiredSync(int $contactId): string
    {
        $value = $this->connection->fetchOne('SELECT contact_ldap_required_sync FROM contact WHERE contact_id = :id', ['id' => $contactId]);
        self::assertIsString($value, "the contact {$contactId} is missing");

        return $value;
    }

    /**
     * The processor as the container builds it, but for its command bus: call it before the first request of the test.
     */
    private function replaceCommandBus(CommandBus $commandBus): void
    {
        $container = self::getContainer();
        $users = $container->get(SessionUserRepository::class);
        self::assertInstanceOf(SessionUserRepository::class, $users);
        $security = $container->get(Security::class);
        self::assertInstanceOf(Security::class, $security);
        $audit = $container->get(SessionActionAudit::class);
        self::assertInstanceOf(SessionActionAudit::class, $audit);

        $container->set(
            RequestLdapSynchronizationProcessor::class,
            new RequestLdapSynchronizationProcessor($commandBus, $users, $security, $audit),
        );
    }
}
