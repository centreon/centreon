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
 * The HTTP wiring of reading one comment: route, access gate, not-found answer and the wire format.
 */
final class GetCommentProviderTest extends ApiTestCase
{
    use CommentsApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/comments/';

    private Connection $connection;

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

        $this->hostName = 'web-' . bin2hex(random_bytes(4));
        $this->hostId = $this->insertHost($this->hostName, $this->insertPoller());
        $this->serviceId = $this->insertService($this->hostId, 'meta_3', displayName: 'Total traffic');
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI . $this->insertComment($this->hostId));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutTheCommentsPage(): void
    {
        $commentId = $this->insertComment($this->hostId);
        $user = $this->loginAsCommentUser($this->connection, accessRight: null, actions: [self::COMMENT_HOSTS, self::COMMENT_SERVICES]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        $response = $this->request('GET', self::URI . $commentId);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to view comments', $response->toArray(false)['message']);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideAccessRights(): iterable
    {
        yield 'read-only' => [self::ACL_ACCESS_READ_ONLY];

        yield 'read-write' => [self::ACL_ACCESS_READ_WRITE];
    }

    #[DataProvider('provideAccessRights')]
    public function testItReturnsAServiceCommentTheUserMaySee(int $accessRight): void
    {
        $commentId = $this->insertComment($this->hostId, $this->serviceId, [
            'author' => 'jdoe',
            'data' => '<b>Disk</b> replaced',
            'entry_time' => 1_700_000_000,
            'persistent' => 0,
            'entry_type' => 2,
        ]);
        $user = $this->loginAsCommentUser($this->connection, $accessRight);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);

        $body = $this->request('GET', self::URI . $commentId, ['headers' => ['accept' => 'application/json']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertIsString($body['entry_time']);
        self::assertSame(1_700_000_000, (new \DateTimeImmutable($body['entry_time']))->getTimestamp());
        unset($body['entry_time']);
        self::assertSame(
            [
                'id' => $commentId,
                'resource_type' => 'service',
                'host' => ['id' => $this->hostId, 'name' => $this->hostName],
                'service' => ['id' => $this->serviceId, 'name' => 'Total traffic', 'description' => 'meta_3'],
                'author' => 'jdoe',
                // stored text is returned as is: rendering it as plain text is the client's job
                'text' => '<b>Disk</b> replaced',
                'persistent' => false,
                'entry_type' => 'downtime',
            ],
            $body,
        );
    }

    public function testAHostCommentHasNoService(): void
    {
        $commentId = $this->insertComment($this->hostId);
        $this->login();

        $body = $this->request('GET', self::URI . $commentId, ['headers' => ['accept' => 'application/json']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame('host', $body['resource_type']);
        // an unset value is left out
        self::assertArrayNotHasKey('service', $body);
    }

    public function testAnUnknownOrDeletedCommentIsNotFound(): void
    {
        $deletedId = $this->insertComment($this->hostId, columns: ['deletion_time' => 1_700_000_500]);
        $this->login();

        $this->request('GET', self::URI . $deletedId);
        self::assertResponseStatusCodeSame(404);

        $this->request('GET', self::URI . '2100000000');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnIdBeyondTheIntegerRangeIsNotFound(): void
    {
        $this->login();

        // one above PHP_INT_MAX, then far beyond it
        $this->request('GET', self::URI . '9223372036854775808');
        self::assertResponseStatusCodeSame(404);

        $this->request('GET', self::URI . str_repeat('9', 40));
        self::assertResponseStatusCodeSame(404);
    }

    public function testACommentOutsideTheScopeOfARestrictedUserIsNotFound(): void
    {
        $commentId = $this->insertComment($this->hostId, $this->serviceId);
        $user = $this->loginAsCommentUser($this->connection, self::ACL_ACCESS_READ_ONLY);
        // the host is granted, not its service
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        $this->request('GET', self::URI . $commentId);

        self::assertResponseStatusCodeSame(404);
    }
}
