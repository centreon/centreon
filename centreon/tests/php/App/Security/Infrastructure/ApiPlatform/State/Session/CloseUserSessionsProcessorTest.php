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

use App\Security\Application\Command\CloseUserSessionsCommand;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Exception\OwnSessionsException;
use App\Security\Domain\Repository\SessionUserRepository;
use App\Security\Infrastructure\ApiPlatform\State\Session\CloseUserSessionsProcessor;
use App\Security\Infrastructure\ApiPlatform\State\Session\SessionActionAudit;
use App\Shared\Application\Command\CommandBus;
use Doctrine\DBAL\Connection;
use Monolog\Level;
use Symfony\Bundle\SecurityBundle\Security;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Security\Infrastructure\ApiPlatform\SessionsApiTestTrait;
use Tests\App\Shared\ApiTestCase;
use Tests\App\Shared\Double\CommandBusSpy;

final class CloseUserSessionsProcessorTest extends ApiTestCase
{
    use SessionsApiTestTrait;

    /** @var array{?string, ?string}|null the platform before forceCloudPlatform() */
    private ?array $previousPlatform = null;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
    }

    protected function tearDown(): void
    {
        if ($this->previousPlatform !== null) {
            [$previousEnv, $previousServer] = $this->previousPlatform;
            if ($previousEnv === null) {
                unset($_ENV['IS_CLOUD_PLATFORM']);
            } else {
                $_ENV['IS_CLOUD_PLATFORM'] = $previousEnv;
            }
            if ($previousServer === null) {
                unset($_SERVER['IS_CLOUD_PLATFORM']);
            } else {
                $_SERVER['IS_CLOUD_PLATFORM'] = $previousServer;
            }
        }

        parent::tearDown();
    }

    public function testAnAdministratorLogsAUserOutOfEveryBrowser(): void
    {
        $adminSession = $this->createWebSession($this->createContact('kicking-admin', admin: true));
        $targetId = $this->createContact('kicked-admin', admin: true);
        $firstSession = $this->createWebSession($targetId);
        $secondSession = $this->createWebSession($targetId, withRefreshToken: true);
        $apiToken = $this->createApiToken($targetId);
        $otherId = $this->createContact('bystander', admin: true);
        $otherSession = $this->createWebSession($otherId);
        $this->requestAs($firstSession, 'GET', self::ENDPOINT);
        self::assertResponseIsSuccessful();

        $this->requestAs($adminSession, 'DELETE', $this->closeSessionsUrl($targetId));

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->sessionCount($targetId));
        foreach ([$firstSession, $secondSession] as $sessionId) {
            self::assertFalse($this->isAuthenticationToken($sessionId));
            self::assertFalse($this->isSecurityToken($sessionId));
        }
        self::assertSame(
            0,
            $this->fetchInt('SELECT COUNT(*) FROM security_authentication_tokens WHERE user_id = :id AND token_type = :type', ['id' => $targetId, 'type' => 'auto']),
        );
        // the session no longer authenticates the browser
        $this->requestAs($firstSession, 'GET', self::ENDPOINT);
        self::assertResponseStatusCodeSame(401);
        // the API tokens of the user are not sessions, and the other users stay logged in
        self::assertTrue($this->isAuthenticationToken($apiToken));
        self::assertSame(1, $this->sessionCount($otherId));
        $this->requestAs($otherSession, 'GET', self::ENDPOINT);
        self::assertResponseIsSuccessful();
    }

    public function testItLogsTheLogoutWithIdsOnly(): void
    {
        $adminId = $this->createContact('logging-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $targetId = $this->createContact('logged-user');
        $this->createWebSession($targetId);
        $this->createWebSession($targetId);
        $log = $this->captureAuthenticationLog();

        $this->requestAs($adminSession, 'DELETE', $this->closeSessionsUrl($targetId));

        self::assertResponseStatusCodeSame(204);
        self::assertSame(
            [['actor_id' => $adminId, 'user_id' => $targetId, 'ended_sessions' => 2]],
            $this->notices($log),
        );
        self::assertStringNotContainsString('logged-user', json_encode($log->getRecords(), \JSON_THROW_ON_ERROR));
    }

    public function testItTellsTheLogoutDoneWhenItsAuditRecordIsLost(): void
    {
        $adminId = $this->createContact('unaudited-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $targetId = $this->createContact('unaudited-user');
        $this->createWebSession($targetId);
        $this->breakAuthenticationLog();
        $log = $this->captureApplicationLog();

        $this->requestAs($adminSession, 'DELETE', $this->closeSessionsUrl($targetId));

        // the logout is committed: the request tells it, the default channel tells the record lost
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->sessionCount($targetId));
        self::assertSame(
            [['actor_id' => $adminId, 'user_id' => $targetId, 'ended_sessions' => 1]],
            $this->contextsAt($log, Level::Critical),
        );
        self::assertTrue($log->hasCriticalThatContains('Action committed, audit record lost'));
    }

    public function testAnAdministratorCannotLogThemselvesOut(): void
    {
        $adminId = $this->createContact('self-kicking-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $this->createWebSession($adminId);
        $log = $this->captureAuthenticationLog();

        $this->requestAs($adminSession, 'DELETE', $this->closeSessionsUrl($adminId));

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to disconnect this user']);
        self::assertSame(2, $this->sessionCount($adminId));
        self::assertSame(
            [['actor_id' => $adminId, 'user_id' => $adminId, 'action' => 'sessions_close_user_sessions', 'refusal' => 'own_sessions']],
            $this->warnings($log),
        );
        $this->requestAs($adminSession, 'GET', self::ENDPOINT);
        self::assertResponseIsSuccessful();
    }

    public function testItAcceptsAUserWithoutSession(): void
    {
        $adminSession = $this->createWebSession($this->createContact('idle-admin', admin: true));

        $this->requestAs($adminSession, 'DELETE', $this->closeSessionsUrl($this->createContact('logged-out-user')));

        self::assertResponseStatusCodeSame(204);
    }

    public function testAUserWithThePageInReadAndWriteModeLogsAUserOut(): void
    {
        $editorId = $this->createContact('sessions-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);
        $targetId = $this->createContact('kicked-user');
        $this->createWebSession($targetId);

        $this->requestAs($this->createWebSession($editorId), 'DELETE', $this->closeSessionsUrl($targetId));

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->sessionCount($targetId));
    }

    public function testAUserWithThePageInReadAndWriteModeCannotLogAnAdministratorOut(): void
    {
        $editorId = $this->createContact('sessions-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);
        $adminId = $this->createContact('protected-admin', admin: true);
        $this->createWebSession($adminId);
        $editorSession = $this->createWebSession($editorId);
        $log = $this->captureAuthenticationLog();

        $this->requestAs($editorSession, 'DELETE', $this->closeSessionsUrl($adminId));

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to disconnect this user']);
        self::assertSame(1, $this->sessionCount($adminId));
        // nothing was done: the audit log tells the attempt, with ids only
        self::assertSame([], $this->notices($log));
        self::assertSame(
            [['actor_id' => $editorId, 'user_id' => $adminId, 'action' => 'sessions_close_user_sessions', 'refusal' => 'administrator_sessions']],
            $this->warnings($log),
        );
        self::assertStringNotContainsString('protected-admin', json_encode($log->getRecords(), \JSON_THROW_ON_ERROR));
    }

    public function testItAuditsALogoutTheHandlerRefuses(): void
    {
        $adminId = $this->createContact('raced-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $targetId = $this->createContact('raced-user');
        $this->createWebSession($targetId);
        $bus = new CommandBusSpy();
        $bus->exception = new OwnSessionsException(new UserId($targetId));
        $this->replaceCommandBus($bus);
        $log = $this->captureAuthenticationLog();

        $this->requestAs($adminSession, 'DELETE', $this->closeSessionsUrl($targetId));

        // as when a check of the voter no longer holds once the handler runs
        self::assertResponseStatusCodeSame(409);
        self::assertSame(
            [['actor_id' => $adminId, 'user_id' => $targetId, 'action' => 'sessions_close_user_sessions', 'refusal' => 'own_sessions']],
            $this->warnings($log),
        );
        self::assertSame([], $this->notices($log));
    }

    public function testOnACloudPlatformAUserWithThePageInReadAndWriteModeCannotLogACloudAdministratorOut(): void
    {
        $this->forceCloudPlatform();
        $editorId = $this->createContact('cloud-sessions-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);
        $editorSession = $this->createWebSession($editorId);
        $cloudAdminId = $this->createContact('cloud-admin');
        $this->makeCloudAdmin($cloudAdminId);
        $this->createWebSession($cloudAdminId);

        $members = $this->requestAs($editorSession, 'GET', self::ENDPOINT)->toArray()['member'] ?? null;

        self::assertResponseIsSuccessful();
        self::assertIsArray($members);
        $cloudAdminRows = array_values(array_filter(
            $members,
            static fn (mixed $member): bool => \is_array($member) && ($member['user']['id'] ?? null) === $cloudAdminId,
        ));
        self::assertCount(1, $cloudAdminRows);
        [$cloudAdminRow] = $cloudAdminRows;
        self::assertIsArray($cloudAdminRow);
        self::assertSame(['is_admin' => false, 'is_cloud_admin' => true], array_intersect_key($cloudAdminRow['user'], ['is_admin' => true, 'is_cloud_admin' => true]));
        self::assertIsArray($cloudAdminRow['actions']);
        self::assertFalse($cloudAdminRow['actions']['log_out']);
        self::assertSame('administrator_sessions', $cloudAdminRow['actions']['log_out_refusal']);

        $this->requestAs($editorSession, 'DELETE', $this->closeSessionsUrl($cloudAdminId));

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->sessionCount($cloudAdminId));
    }

    /**
     * The read-write access to the Administration menu does not stand for the one to its Sessions page.
     */
    public function testAUserWithTheSessionsPageInReadOnlyModeUnderAReadAndWriteMenuTakesNoAction(): void
    {
        $viewerId = $this->createContact('mixed-grant-user');
        $this->grantSessionsPages($viewerId, [5 => self::ACL_ACCESS_READ_WRITE, 504 => self::ACL_ACCESS_READ_ONLY]);
        $viewerSession = $this->createWebSession($viewerId);
        $targetId = $this->createContact('mixed-grant-target');
        $this->createWebSession($targetId);

        $members = $this->requestAs($viewerSession, 'GET', self::ENDPOINT)->toArray()['member'] ?? null;

        self::assertResponseIsSuccessful();
        self::assertIsArray($members);
        self::assertNotEmpty($members);
        foreach ($members as $member) {
            self::assertIsArray($member);
            self::assertNull($member['actions']);
        }

        $this->requestAs($viewerSession, 'DELETE', $this->closeSessionsUrl($targetId));

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->sessionCount($targetId));
    }

    public function testItGivesTheCommandTheAuthenticatedUserAsTheActor(): void
    {
        $editorId = $this->createContact('acting-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);
        $editorSession = $this->createWebSession($editorId);
        $targetId = $this->createContact('acted-on-user');
        $bus = new CommandBusSpy();
        $bus->result = 0;
        $this->replaceCommandBus($bus);

        $this->requestAs($editorSession, 'DELETE', $this->closeSessionsUrl($targetId));

        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $bus->executed);
        $command = $bus->executed[0];
        self::assertInstanceOf(CloseUserSessionsCommand::class, $command);
        self::assertSame($editorId, $command->actor->userId->value);
        self::assertSame($targetId, $command->userId->value);
    }

    /**
     * Through the bus the processor dispatches to, should the voter let it through: the handler refuses, and API
     * Platform answers its refusal with a 409.
     */
    public function testTheHandlerRefusesTheOwnSessionsThroughTheBusAsAConflict(): void
    {
        $userId = $this->createContact('self-acting-user');
        $this->createWebSession($userId);
        $bus = self::getContainer()->get(CommandBus::class);
        self::assertInstanceOf(CommandBus::class, $bus);

        try {
            $bus->execute(new CloseUserSessionsCommand(new UserId($userId), new ActingUser(new UserId($userId), false)));
            self::fail('A user ending their own sessions must be refused.');
        } catch (OwnSessionsException $exception) {
            self::assertSame(409, $this->statusOf($exception));
        }

        self::assertSame(1, $this->sessionCount($userId));
    }

    public function testAUserWithThePageInReadAndWriteModeCannotLogThemselvesOut(): void
    {
        $editorId = $this->createContact('sessions-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);

        $this->requestAs($this->createWebSession($editorId), 'DELETE', $this->closeSessionsUrl($editorId));

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->sessionCount($editorId));
    }

    public function testItRefusesAUserWithThePageInReadOnlyMode(): void
    {
        $readerId = $this->createContact('sessions-reader');
        $this->grantSessionsPage($readerId, self::ACL_ACCESS_READ_ONLY);
        $targetId = $this->createContact('protected-user');
        $this->createWebSession($targetId);

        $this->requestAs($this->createWebSession($readerId), 'DELETE', $this->closeSessionsUrl($targetId));

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to disconnect this user']);
        self::assertSame(1, $this->sessionCount($targetId));
    }

    public function testItRefusesAUserWithoutThePage(): void
    {
        $targetId = $this->createContact('protected-user');
        $this->createWebSession($targetId);

        $this->requestAs($this->createWebSession($this->createContact('stranger')), 'DELETE', $this->closeSessionsUrl($targetId));

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->sessionCount($targetId));
    }

    public function testItRefusesAnApiTokenEvenOfAnAdministrator(): void
    {
        $this->createApiUser($this->connection, 'token-admin', admin: true);
        $this->login('token-admin');
        $targetId = $this->createContact('protected-user');
        $this->createWebSession($targetId);

        $this->request('DELETE', $this->closeSessionsUrl($targetId));

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->sessionCount($targetId));
    }

    public function testItRefusesAnonymousRequests(): void
    {
        $targetId = $this->createContact('protected-user');
        $this->createWebSession($targetId);

        $this->requestAs(null, 'DELETE', $this->closeSessionsUrl($targetId));

        self::assertResponseStatusCodeSame(401);
        self::assertSame(1, $this->sessionCount($targetId));
    }

    public function testItAnswersNotFoundForAnUnknownUser(): void
    {
        $adminSession = $this->createWebSession($this->createContact('searching-admin', admin: true));
        $unknownId = $this->unknownContactId();

        $this->requestAs($adminSession, 'DELETE', $this->closeSessionsUrl($unknownId));

        self::assertResponseStatusCodeSame(404);
    }

    public function testItRefusesAReadOnlyUserBeforeTellingWhetherTheUserExists(): void
    {
        $readerId = $this->createContact('probing-reader');
        $this->grantSessionsPage($readerId, self::ACL_ACCESS_READ_ONLY);
        $unknownId = $this->unknownContactId();

        $this->requestAs($this->createWebSession($readerId), 'DELETE', $this->closeSessionsUrl($unknownId));

        self::assertResponseStatusCodeSame(403);
    }

    public function testItAnswersNotFoundToAUserInReadAndWriteModeForAnUnknownUser(): void
    {
        $editorId = $this->createContact('probing-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);
        $unknownId = $this->unknownContactId();

        $this->requestAs($this->createWebSession($editorId), 'DELETE', $this->closeSessionsUrl($unknownId));

        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('provideInvalidIds')]
    public function testItAnswersNotFoundForAnInvalidId(string $id): void
    {
        $adminSession = $this->createWebSession($this->createContact('strict-admin', admin: true));

        $this->requestAs($adminSession, 'DELETE', self::ENDPOINT . "/users/{$id}");

        self::assertResponseStatusCodeSame(404);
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

        $container->set(CloseUserSessionsProcessor::class, new CloseUserSessionsProcessor($commandBus, $users, $security, $audit));
    }

    /**
     * Runs the next requests on a Cloud platform, as PatchServiceCommandHandlerTestCase does: the repositories read
     * IS_CLOUD_PLATFORM when the container builds them, which the client does again before each request.
     */
    private function forceCloudPlatform(): void
    {
        $previousEnv = $_ENV['IS_CLOUD_PLATFORM'] ?? null;
        $previousServer = $_SERVER['IS_CLOUD_PLATFORM'] ?? null;
        $this->previousPlatform ??= [\is_string($previousEnv) ? $previousEnv : null, \is_string($previousServer) ? $previousServer : null];
        $_ENV['IS_CLOUD_PLATFORM'] = $_SERVER['IS_CLOUD_PLATFORM'] = '1';
    }

    /**
     * The HTTP status API Platform answers for the exception: the first class of its map the exception is one of.
     */
    private function statusOf(\Throwable $exception): ?int
    {
        $exceptionToStatus = self::getContainer()->getParameter('api_platform.exception_to_status');
        self::assertIsArray($exceptionToStatus);
        foreach ($exceptionToStatus as $class => $status) {
            if (\is_string($class) && is_a($exception, $class) && \is_int($status)) {
                return $status;
            }
        }

        return null;
    }
}
