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
 * The HTTP wiring of the comment form's service selector: route, access gate, query parameters and the collection
 * format. What the listing keeps is pinned by the repository's integration test, how a service is named by its
 * transformer's unit test.
 */
final class ListCommentServiceChoicesProviderTest extends ApiTestCase
{
    use CommentsApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/comments/services';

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
        $this->tag = 'sch' . bin2hex(random_bytes(4));
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{int|null, list<string>}>
     */
    public static function provideMissingRights(): iterable
    {
        yield 'without the page' => [null, [self::COMMENT_SERVICES]];

        yield 'with the page read-only' => [self::ACL_ACCESS_READ_ONLY, [self::COMMENT_SERVICES]];

        yield 'without the service right' => [self::ACL_ACCESS_READ_WRITE, [self::COMMENT_HOSTS]];
    }

    /**
     * @param list<string> $actions
     */
    #[DataProvider('provideMissingRights')]
    public function testItIsForbiddenWithoutTheRightToCommentServices(?int $accessRight, array $actions): void
    {
        $this->loginAsCommentUser($this->connection, $accessRight, $actions);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to comment services', $response->toArray(false)['message']);
    }

    public function testARestrictedUserIsOfferedTheServicesItsAccessGroupsGrant(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $grantedId = $this->insertService($hostId, 'check_ping', displayName: 'Ping');
        $this->insertService($hostId, 'check_disk', displayName: 'Disk');
        $user = $this->loginAsCommentUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::COMMENT_SERVICES]);
        $this->grantInAclCache($user['accessGroupId'], $hostId, $grantedId);

        $body = $this->request('GET', self::URI, ['query' => ['name' => ['lk' => $this->tag]]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame(
            ['host_id' => $hostId, 'service_id' => $grantedId, 'name' => "{$this->tag}-web / Ping"],
            array_intersect_key($member[0], array_flip(['host_id', 'service_id', 'name'])),
        );
        self::assertEqualsCanonicalizing(['@id', '@type', 'host_id', 'service_id', 'name'], array_keys($member[0]));
    }

    public function testTheNameFilterTheSortAndThePaginationCombine(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $dbId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $webPingId = $this->insertService($webId, 'ping', displayName: 'Ping');
        $dbPingId = $this->insertService($dbId, 'ping', displayName: 'Ping');
        $dbDiskId = $this->insertService($dbId, 'disk', displayName: 'Disk');
        $this->login();

        $all = ['name' => ['lk' => $this->tag]];
        self::assertSame(["{$this->tag}-db / Disk", "{$this->tag}-db / Ping", "{$this->tag}-web / Ping"], $this->names($all));
        self::assertSame(["{$this->tag}-web / Ping", "{$this->tag}-db / Ping", "{$this->tag}-db / Disk"], $this->names([...$all, 'sort' => ['name' => 'DESC']]));
        // the name filter matches the host name or the service name
        self::assertSame(["{$this->tag}-db / Ping", "{$this->tag}-web / Ping"], $this->names(['name' => ['lk' => 'Ping']], among: [$webPingId, $dbPingId, $dbDiskId]));

        $page = $this->request('GET', self::URI, ['query' => [...$all, 'page' => '2', 'itemsPerPage' => '2']])->toArray();
        self::assertSame(3, $page['totalItems']);
        Assert::isList($page['member']);
        self::assertSame([$webPingId], array_column($page['member'], 'service_id'));
    }

    public function testTheHostAndServiceIdsNarrowTheChoicesWithinWhatTheUserMaySee(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $grantedId = $this->insertService($webId, 'ping', displayName: 'Ping');
        $hiddenId = $this->insertService($webId, 'disk');
        $dbId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $dbPingId = $this->insertService($dbId, 'ping');
        $user = $this->loginAsCommentUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::COMMENT_SERVICES]);
        $this->grantInAclCache($user['accessGroupId'], $webId, $grantedId);
        $this->grantInAclCache($user['accessGroupId'], $dbId, $dbPingId);

        $body = $this->request('GET', self::URI, ['query' => ['host_id' => (string) $webId, 'service_id' => (string) $grantedId]])->toArray();
        self::assertResponseStatusCodeSame(200);
        Assert::isList($body['member']);
        Assert::allIsArray($body['member']);
        self::assertSame([['host_id' => $webId, 'service_id' => $grantedId, 'name' => "{$this->tag}-web / Ping"]], array_map(
            static fn (array $item): array => array_intersect_key($item, array_flip(['host_id', 'service_id', 'name'])),
            $body['member'],
        ));

        // each id narrows on its own, and a service the user may not see, or asked on another host, is not found
        self::assertSame([$grantedId], $this->serviceIds(['host_id' => (string) $webId]));
        self::assertSame([$dbPingId], $this->serviceIds(['service_id' => (string) $dbPingId]));
        self::assertSame([], $this->serviceIds(['host_id' => (string) $webId, 'service_id' => (string) $hiddenId]));
        self::assertSame([], $this->serviceIds(['host_id' => (string) $dbId, 'service_id' => (string) $grantedId]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideBadParameters(): iterable
    {
        yield 'name without operator' => [['name' => 'web']];

        yield 'host id not a positive integer' => [['host_id' => '0']];

        yield 'service id not a positive integer' => [['service_id' => 'ping']];

        yield 'sort on an unknown field' => [['sort' => ['host_id' => 'asc']]];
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
     * @param list<int>|null $among keeps only these services, when the query does not filter on the tag
     *
     * @return list<string>
     */
    private function names(array $query, ?array $among = null): array
    {
        $body = $this->request('GET', self::URI, ['query' => [...$query, 'itemsPerPage' => '1000']])->toArray();
        self::assertResponseStatusCodeSame(200);

        /** @var list<array{service_id: int, name: string}> $member */
        $member = $body['member'];
        if ($among !== null) {
            $member = array_values(array_filter($member, static fn (array $choice): bool => in_array($choice['service_id'], $among, true)));
        }

        return array_column($member, 'name');
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<int>
     */
    private function serviceIds(array $query): array
    {
        $body = $this->request('GET', self::URI, ['query' => $query])->toArray();
        self::assertResponseStatusCodeSame(200);

        /** @var list<array{service_id: int}> $member */
        $member = $body['member'];

        return array_column($member, 'service_id');
    }
}
