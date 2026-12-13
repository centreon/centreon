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

use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentResource;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeRows;
use Tests\App\Shared\ApiTestCase;

/**
 * A direct call, authenticated by an API token, reaches the comments only with the contact's "Reach API Realtime"
 * right, whatever session cookie it also carries; a call of the web interface, authenticated by its session alone,
 * never needs it.
 */
final class CommentsRealtimeApiAccessTest extends ApiTestCase
{
    use CommentsApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/comments';

    /** each operation the tests send, as the resource declares it */
    private const OPERATIONS = [
        'list' => 'GET /monitoring/comments',
        'get' => 'GET /monitoring/comments/{id}',
        'hosts' => 'GET /monitoring/comments/hosts',
        'services' => 'GET /monitoring/comments/services',
        'add' => 'POST /monitoring/comments',
        'delete' => 'DELETE /monitoring/comments/{id}',
    ];

    private Connection $connection;

    private int $pollerId;

    private int $hostId;

    private int $serviceId;

    private string $hostName;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->pollerId = $this->insertPoller();
        $this->hostName = 'rt-' . bin2hex(random_bytes(4));
        $this->hostId = $this->insertHost($this->hostName, $this->pollerId);
        $this->serviceId = $this->insertService($this->hostId, 'ping');

        $this->useTestVarLibDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTestVarLibDirectory();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{key-of<self::OPERATIONS>}>
     */
    public static function provideOperations(): iterable
    {
        foreach (self::provideOperationsAndStatuses() as $name => [$operation]) {
            yield $name => [$operation];
        }
    }

    /**
     * @param key-of<self::OPERATIONS> $operation
     */
    #[DataProvider('provideOperations')]
    public function testATokenWithoutTheRealtimeRightIsForbiddenEverywhere(string $operation): void
    {
        $this->loginAsGrantedUser(reachApiRealtime: false);

        $this->send($operation);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAManualApiTokenWithoutTheRealtimeRightIsForbidden(): void
    {
        $this->loginAsGrantedUser(reachApiRealtime: false);
        $this->connection->update('security_authentication_tokens', ['token_type' => 'manual'], ['token' => $this->token]);

        $this->send('add');

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{key-of<self::OPERATIONS>, int}>
     */
    public static function provideOperationsAndStatuses(): iterable
    {
        yield 'list' => ['list', 200];

        yield 'get' => ['get', 200];

        yield 'host choices' => ['hosts', 200];

        yield 'service choices' => ['services', 200];

        yield 'add' => ['add', 202];

        yield 'delete' => ['delete', 202];
    }

    public function testEveryOperationOfTheResourceIsCovered(): void
    {
        $covered = array_map(static fn (array $row): string => self::OPERATIONS[$row[0]], iterator_to_array(self::provideOperationsAndStatuses()));

        self::assertEqualsCanonicalizing($this->declaredOperations(CommentResource::class), array_values($covered));
    }

    /**
     * @param key-of<self::OPERATIONS> $operation
     */
    #[DataProvider('provideOperationsAndStatuses')]
    public function testATokenWithTheRealtimeRightIsAllowed(string $operation, int $status): void
    {
        $this->loginAsGrantedUser(reachApiRealtime: true);

        $this->send($operation);

        self::assertResponseStatusCodeSame($status);
    }

    /**
     * @param key-of<self::OPERATIONS> $operation
     */
    #[DataProvider('provideOperationsAndStatuses')]
    public function testTheWebInterfaceIsAllowedWithoutTheRealtimeRight(string $operation, int $status): void
    {
        $user = $this->loginAsGrantedUser(reachApiRealtime: false);
        $headers = $this->switchToWebSession($this->connection, $user['contactId']);

        $this->send($operation, $headers);

        self::assertResponseStatusCodeSame($status);
    }

    public function testTheWebInterfaceStillNeedsTheRightsOfTheOperation(): void
    {
        $user = $this->loginAsCommentUser(
            $this->connection,
            self::ACL_ACCESS_READ_ONLY,
            [self::COMMENT_HOSTS, self::COMMENT_SERVICES],
            reachApiRealtime: false,
        );
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $headers = $this->switchToWebSession($this->connection, $user['contactId']);

        $this->send('add', $headers);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testATokenWithoutTheRealtimeRightIsForbiddenEvenAlongsideTheSessionOfItsUser(): void
    {
        $user = $this->loginAsGrantedUser(reachApiRealtime: false);
        $headers = $this->openWebSession($this->connection, $user['contactId']);

        $this->send('add', $headers);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testATokenWithoutTheRealtimeRightIsForbiddenEvenAlongsideTheSessionOfAnAdmin(): void
    {
        $this->loginAsGrantedUser(reachApiRealtime: false);
        $headers = $this->openWebSession($this->connection, $this->adminContactId());

        $this->send('add', $headers);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testATokenAlongsideTheSessionOfAnAdminActsAsItsOwnUser(): void
    {
        $user = $this->loginAsGrantedUser(reachApiRealtime: true);
        $headers = $this->openWebSession($this->connection, $this->adminContactId());
        $notBefore = time();

        $this->send('add', $headers);

        self::assertResponseStatusCodeSame(202);
        // signed by the token's user, not by the admin of the session
        self::assertSame(
            ["EXTERNALCMD:{$this->pollerId}:[<ts>] ADD_HOST_COMMENT;{$this->hostName};1;{$user['alias']};Rebooting"],
            $this->sentCommands($notBefore),
        );
    }

    /**
     * @return iterable<string, array{bool, int}>
     */
    public static function provideTokenRights(): iterable
    {
        yield 'with the realtime right' => [true, 202];

        yield 'without the realtime right' => [false, 403];
    }

    #[DataProvider('provideTokenRights')]
    public function testATokenAlongsideAnUnknownSessionCookieIsJudgedOnTheToken(bool $reachApiRealtime, int $status): void
    {
        $this->loginAsGrantedUser($reachApiRealtime);
        $headers = $this->sendSessionCookie(bin2hex(random_bytes(16)));

        $this->send('add', $headers);

        self::assertResponseStatusCodeSame($status);
    }

    public function testATokenWithTheRealtimeRightAddsAndDeletesComments(): void
    {
        $user = $this->loginAsGrantedUser(reachApiRealtime: true);
        $commentId = $this->insertComment($this->hostId, columns: ['internal_id' => 83, 'instance_id' => $this->pollerId]);
        $notBefore = time();

        $this->request('POST', self::URI, ['json' => ['resources' => [['host_id' => $this->hostId]], 'text' => 'Rebooting']]);
        self::assertResponseStatusCodeSame(202);
        $this->request('DELETE', self::URI . '/' . $commentId);
        self::assertResponseStatusCodeSame(202);

        $commands = $this->sentCommands($notBefore);
        sort($commands);
        self::assertSame(
            [
                "EXTERNALCMD:{$this->pollerId}:[<ts>] ADD_HOST_COMMENT;{$this->hostName};1;{$user['alias']};Rebooting",
                "EXTERNALCMD:{$this->pollerId}:[<ts>] DEL_HOST_COMMENT;83",
            ],
            $commands,
        );
    }

    /**
     * @return array{alias: string, contactId: int, accessGroupId: int}
     */
    private function loginAsGrantedUser(bool $reachApiRealtime): array
    {
        $user = $this->loginAsCommentUser(
            $this->connection,
            self::ACL_ACCESS_READ_WRITE,
            [self::COMMENT_HOSTS, self::COMMENT_SERVICES],
            $reachApiRealtime,
        );
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);

        return $user;
    }

    private function adminContactId(): int
    {
        $contactId = $this->connection->fetchOne("SELECT contact_id FROM contact WHERE contact_alias = 'admin' AND contact_admin = '1'");
        self::assertIsNumeric($contactId, 'the admin contact is missing from the fixtures');

        return (int) $contactId;
    }

    /**
     * @param key-of<self::OPERATIONS> $operation
     * @param array<string, string> $headers
     */
    private function send(string $operation, array $headers = []): void
    {
        [$method, $uriTemplate] = explode(' ', self::OPERATIONS[$operation]);
        $options = ['headers' => $headers];
        if ($method === 'POST') {
            $options['json'] = ['resources' => [['host_id' => $this->hostId]], 'text' => 'Rebooting'];
        }
        $uri = str_contains($uriTemplate, '{id}') ? str_replace('{id}', (string) $this->insertComment($this->hostId), $uriTemplate) : $uriTemplate;

        $this->request($method, '/api' . $uri, $options);
    }
}
