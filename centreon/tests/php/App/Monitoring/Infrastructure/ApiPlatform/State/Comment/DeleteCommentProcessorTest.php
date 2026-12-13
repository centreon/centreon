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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\Comment;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Monitoring\Infrastructure\ApiPlatform\CommentsApiTestTrait;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeRows;
use Tests\App\Shared\ApiTestCase;

/**
 * The HTTP wiring of deleting a comment: route, access gates, not-found answer and the engine command written.
 */
final class DeleteCommentProcessorTest extends ApiTestCase
{
    use CommentsApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/comments/';

    private Connection $connection;

    private int $pollerId;

    private int $hostId;

    private int $serviceId;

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
        $this->hostId = $this->insertHost('web-' . bin2hex(random_bytes(4)), $this->pollerId);
        $this->serviceId = $this->insertService($this->hostId, 'ping');

        $this->useTemporaryVarLibDirectory();
    }

    protected function tearDown(): void
    {
        $this->restoreVarLibDirectory();

        parent::tearDown();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('DELETE', self::URI . $this->insertComment($this->hostId));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItAsksTheEngineHoldingTheCommentToDeleteIt(): void
    {
        $commentId = $this->insertComment($this->hostId, $this->serviceId, ['internal_id' => 81, 'instance_id' => $this->pollerId]);
        $this->login();
        $notBefore = time();

        $response = $this->request('DELETE', self::URI . $commentId);

        self::assertResponseStatusCodeSame(202);
        self::assertSame('', $response->getContent());
        self::assertSame(["EXTERNALCMD:{$this->pollerId}:[<ts>] DEL_SVC_COMMENT;81"], $this->sentCommands($notBefore));
        self::assertCount(1, $this->centcoreEntries());
    }

    public function testARestrictedUserWithTheRightsDeletesAHostCommentItsAccessGroupsGrant(): void
    {
        $commentId = $this->insertComment($this->hostId, columns: ['internal_id' => 82]);
        $user = $this->loginAsCommentUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::COMMENT_HOSTS]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $notBefore = time();

        $this->request('DELETE', self::URI . $commentId);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(["EXTERNALCMD:{$this->pollerId}:[<ts>] DEL_HOST_COMMENT;82"], $this->sentCommands($notBefore));
    }

    /**
     * @return iterable<string, array{int|null, list<string>, bool, string}>
     */
    public static function provideMissingRights(): iterable
    {
        yield 'without the page' => [null, [self::COMMENT_HOSTS, self::COMMENT_SERVICES], false, 'You are not allowed to delete comments'];

        yield 'with the page read-only' => [self::ACL_ACCESS_READ_ONLY, [self::COMMENT_HOSTS, self::COMMENT_SERVICES], false, 'You are not allowed to delete comments'];

        yield 'a host comment without the host right' => [self::ACL_ACCESS_READ_WRITE, [self::COMMENT_SERVICES], false, 'You are not allowed to delete this comment'];

        yield 'a service comment without the service right' => [self::ACL_ACCESS_READ_WRITE, [self::COMMENT_HOSTS], true, 'You are not allowed to delete this comment'];
    }

    /**
     * @param list<string> $actions
     */
    #[DataProvider('provideMissingRights')]
    public function testItIsForbiddenWithoutTheRights(?int $accessRight, array $actions, bool $onService, string $message): void
    {
        $commentId = $this->insertComment($this->hostId, $onService ? $this->serviceId : 0);
        $user = $this->loginAsCommentUser($this->connection, $accessRight, $actions);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);

        $response = $this->request('DELETE', self::URI . $commentId);

        self::assertResponseStatusCodeSame(403);
        self::assertSame($message, $response->toArray(false)['message']);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAnUnknownOrDeletedCommentIsNotFound(): void
    {
        $deletedId = $this->insertComment($this->hostId, columns: ['deletion_time' => 1_700_000_500]);
        $this->login();

        $this->request('DELETE', self::URI . $deletedId);
        self::assertResponseStatusCodeSame(404);

        $this->request('DELETE', self::URI . '2100000000');
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAnIdBeyondTheIntegerRangeIsNotFound(): void
    {
        $this->login();

        // one above PHP_INT_MAX, then far beyond it
        $this->request('DELETE', self::URI . '9223372036854775808');
        self::assertResponseStatusCodeSame(404);

        $this->request('DELETE', self::URI . str_repeat('9', 40));
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testACommentOutsideTheScopeOfARestrictedUserIsNotFound(): void
    {
        $commentId = $this->insertComment($this->hostId, $this->serviceId);
        $user = $this->loginAsCommentUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::COMMENT_HOSTS, self::COMMENT_SERVICES]);
        // the host is granted, not its service
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        $this->request('DELETE', self::URI . $commentId);

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testItAnswersUnavailableWhenTheCommandCannotBeHandedToTheEngine(): void
    {
        $commentId = $this->insertComment($this->hostId);
        $this->restoreVarLibDirectory();
        $this->useTemporaryVarLibDirectory(withCentcore: false);
        $this->login();

        $this->request('DELETE', self::URI . $commentId);

        self::assertResponseStatusCodeSame(503);
    }
}
