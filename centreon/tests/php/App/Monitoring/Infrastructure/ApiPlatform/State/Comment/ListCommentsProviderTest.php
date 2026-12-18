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
use Webmozart\Assert\Assert;

/**
 * The HTTP wiring of the comment listing: route, access gate, query parameters and the collection format. What
 * each filter and sort keeps is pinned by the repository's integration test.
 */
final class ListCommentsProviderTest extends ApiTestCase
{
    use CommentsApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/comments';

    private Connection $connection;

    private int $pollerId;

    /** every host is named after it, and every listing filters on it: rows other tests leave never show up */
    private string $tag;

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
        $this->tag = 'lst' . bin2hex(random_bytes(4));
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutTheCommentsPage(): void
    {
        $this->loginAsCommentUser($this->connection, accessRight: null, actions: [self::COMMENT_HOSTS, self::COMMENT_SERVICES]);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to list comments', $response->toArray(false)['message']);
    }

    public function testItListsTheActiveCommentsMostRecentFirst(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'ping', displayName: 'Ping');
        $older = $this->insertComment($hostId, columns: ['entry_time' => 1_700_000_001, 'author' => 'jdoe', 'data' => 'Rebooting', 'entry_type' => 1]);
        $newer = $this->insertComment($hostId, $serviceId, ['entry_time' => 1_700_000_002]);
        $this->insertComment($hostId, columns: ['entry_time' => 1_700_000_003, 'deletion_time' => 1_700_000_004]);
        $this->login();

        $body = $this->request('GET', self::URI, ['query' => ['host_name' => ['lk' => $this->tag]]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(2, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame([$newer, $older], array_column($member, 'id'));
        self::assertSame("/api/monitoring/comments/{$older}", $member[1]['@id']);
        self::assertEqualsCanonicalizing(
            ['@id', '@type', 'id', 'resource_type', 'host', 'author', 'text', 'entry_time', 'persistent', 'entry_type'],
            array_keys($member[1]),
        );
        self::assertSame('host', $member[1]['resource_type']);
        Assert::isArray($member[1]['host']);
        self::assertSame(['id' => $hostId, 'name' => "{$this->tag}-web"], array_intersect_key($member[1]['host'], array_flip(['id', 'name'])));
        Assert::isArray($member[0]['service']);
        self::assertSame(
            ['id' => $serviceId, 'name' => 'Ping', 'description' => 'ping'],
            array_intersect_key($member[0]['service'], array_flip(['id', 'name', 'description'])),
        );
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
    public function testARestrictedUserListsTheCommentsItsAccessGroupsGrant(int $accessRight): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'ping');
        $granted = $this->insertComment($hostId);
        $this->insertComment($hostId, $serviceId);
        $user = $this->loginAsCommentUser($this->connection, $accessRight);
        $this->grantInAclCache($user['accessGroupId'], $hostId);

        self::assertSame([$granted], $this->ids(['host_name' => ['lk' => $this->tag]]));
    }

    public function testTheFiltersTheSortAndThePaginationCombine(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $pingId = $this->insertService($webId, 'ping', displayName: 'Ping');
        $diskId = $this->insertService($webId, 'disk', displayName: 'Disk');
        $hostComment = $this->insertComment($webId, columns: ['author' => 'amy', 'persistent' => 0]);
        $pingAmy = $this->insertComment($webId, $pingId, ['author' => 'amy', 'persistent' => 0, 'data' => 'Link down']);
        $diskBob = $this->insertComment($webId, $diskId, ['author' => 'bob', 'persistent' => 0, 'data' => 'Disk full']);
        $pingCat = $this->insertComment($webId, $pingId, ['author' => 'cat', 'persistent' => 1, 'data' => 'Link flapping']);
        $this->login();

        $query = ['host_name' => ['lk' => $this->tag], 'type' => 'service', 'sort' => ['author' => 'DESC']];
        self::assertSame([$pingCat, $diskBob, $pingAmy], $this->ids($query));
        self::assertSame([$diskBob, $pingAmy], $this->ids([...$query, 'persistent' => 'false']));
        self::assertSame([$pingCat, $pingAmy], $this->ids([...$query, 'service_name' => ['lk' => 'pin']]));
        self::assertSame([$pingCat, $pingAmy], $this->ids([...$query, 'text' => ['lk' => 'link']]));
        self::assertSame([$pingAmy], $this->ids([...$query, 'author' => ['lk' => 'my']]));
        self::assertSame([$diskBob], $this->ids([...$query, 'search' => 'full']));
        self::assertSame([$hostComment], $this->ids([...$query, 'type' => 'host']));
        self::assertSame([$pingAmy, $pingCat, $diskBob], $this->ids([...$query, 'sort' => ['service_name' => 'desc', 'author' => 'asc']]));

        $page = $this->request('GET', self::URI, ['query' => [...$query, 'page' => '2', 'itemsPerPage' => '2']])->toArray();
        self::assertSame(3, $page['totalItems']);
        Assert::isList($page['member']);
        self::assertSame([$pingAmy], array_column($page['member'], 'id'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideBadParameters(): iterable
    {
        yield 'unknown resource type' => [['type' => 'meta']];

        yield 'persistent not a boolean' => [['persistent' => 'maybe']];

        yield 'host name without operator' => [['host_name' => 'web']];

        yield 'sort on an unknown field' => [['sort' => ['text' => 'asc']]];

        yield 'sort in an unknown direction' => [['sort' => ['author' => 'up']]];

        yield 'page not positive' => [['page' => '0']];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('provideBadParameters')]
    public function testABadParameterIsABadRequest(array $query): void
    {
        $this->login();

        $this->request('GET', self::URI, ['query' => $query]);

        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<int>
     */
    private function ids(array $query): array
    {
        $body = $this->request('GET', self::URI, ['query' => $query])->toArray();
        self::assertResponseStatusCodeSame(200);

        /** @var list<array{id: int}> $member */
        $member = $body['member'];

        return array_column($member, 'id');
    }
}
