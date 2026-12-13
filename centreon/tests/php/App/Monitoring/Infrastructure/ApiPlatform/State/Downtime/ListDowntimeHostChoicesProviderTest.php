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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\Downtime;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Monitoring\Infrastructure\ApiPlatform\DowntimesApiTestTrait;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeRows;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

/**
 * The HTTP wiring of the downtime form's host selector: route, access gate, query parameters and the collection
 * format. What the listing keeps is pinned by the repository's integration test.
 */
final class ListDowntimeHostChoicesProviderTest extends ApiTestCase
{
    use DowntimesApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/downtimes/hosts';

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
        $this->tag = 'hdc' . bin2hex(random_bytes(4));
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
        yield 'without the page' => [null, [self::SCHEDULE_HOST_DOWNTIMES]];

        yield 'with the page read-only' => [self::ACL_ACCESS_READ_ONLY, [self::SCHEDULE_HOST_DOWNTIMES]];

        yield 'without the host right' => [self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_SERVICE_DOWNTIMES]];
    }

    /**
     * @param list<string> $actions
     */
    #[DataProvider('provideMissingRights')]
    public function testItIsForbiddenWithoutTheRightToScheduleHostDowntimes(?int $accessRight, array $actions): void
    {
        $this->loginAsDowntimeUser($this->connection, $accessRight, $actions);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to schedule host downtimes', $response->toArray(false)['message']);
    }

    public function testARestrictedUserIsOfferedTheHostsItsAccessGroupsGrant(): void
    {
        $grantedId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $this->insertHost("{$this->tag}-db", $this->pollerId);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES]);
        $this->grantInAclCache($user['accessGroupId'], $grantedId);

        $body = $this->request('GET', self::URI, ['query' => ['name' => ['lk' => $this->tag]]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame(['id' => $grantedId, 'name' => "{$this->tag}-web"], array_intersect_key($member[0], array_flip(['id', 'name'])));
        self::assertEqualsCanonicalizing(['@id', '@type', 'id', 'name'], array_keys($member[0]));
    }

    public function testAnExactIdResolvesAHostWithinWhatTheUserMaySee(): void
    {
        $grantedId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $hiddenId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES]);
        $this->grantInAclCache($user['accessGroupId'], $grantedId);

        $body = $this->request('GET', self::URI, ['query' => ['id' => (string) $grantedId]])->toArray();
        self::assertResponseStatusCodeSame(200);
        Assert::isList($body['member']);
        Assert::allIsArray($body['member']);
        self::assertSame([['id' => $grantedId, 'name' => "{$this->tag}-web"]], array_map(
            static fn (array $item): array => array_intersect_key($item, array_flip(['id', 'name'])),
            $body['member'],
        ));

        // a host the user may not see is not found, as an unknown one
        self::assertSame([], $this->ids(['id' => (string) $hiddenId]));
        self::assertSame([], $this->ids(['id' => '2100000000']));
    }

    public function testTheNameFilterTheSortAndThePaginationCombine(): void
    {
        $aId = $this->insertHost("{$this->tag}-a", $this->pollerId);
        $bId = $this->insertHost("{$this->tag}-b", $this->pollerId);
        $cId = $this->insertHost("{$this->tag}-c", $this->pollerId);
        $this->login();

        self::assertSame([$aId, $bId, $cId], $this->ids(['name' => ['lk' => $this->tag]]));
        self::assertSame([$cId, $bId, $aId], $this->ids(['name' => ['lk' => $this->tag], 'sort' => ['name' => 'desc']]));
        self::assertSame([$aId, $bId, $cId], $this->ids(['name' => ['lk' => $this->tag], 'sort' => ['name' => 'ASC']]));

        $page = $this->request('GET', self::URI, ['query' => ['name' => ['lk' => $this->tag], 'page' => '2', 'itemsPerPage' => '2']])->toArray();
        self::assertSame(3, $page['totalItems']);
        Assert::isList($page['member']);
        self::assertSame([$cId], array_column($page['member'], 'id'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideBadParameters(): iterable
    {
        yield 'name without operator' => [['name' => 'web']];

        yield 'id not a positive integer' => [['id' => 'web']];

        yield 'sort on an unknown field' => [['sort' => ['id' => 'asc']]];

        yield 'sort in an unknown direction' => [['sort' => ['name' => 'up']]];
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
