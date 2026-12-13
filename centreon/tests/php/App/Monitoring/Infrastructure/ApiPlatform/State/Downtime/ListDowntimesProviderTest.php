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
 * The HTTP wiring of the downtime listing: route, access gate, query parameters, the default status filter and
 * the collection format. What each filter and sort keeps is pinned by the repository's integration test.
 */
final class ListDowntimesProviderTest extends ApiTestCase
{
    use DowntimesApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/downtimes';

    private Connection $connection;

    private int $pollerId;

    private int $now;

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
        $this->now = time();
        $this->tag = 'lsd' . bin2hex(random_bytes(4));
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutTheDowntimesPage(): void
    {
        $this->loginAsDowntimeUser($this->connection, accessRight: null, actions: [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES]);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to list downtimes', $response->toArray(false)['message']);
    }

    public function testByDefaultItListsTheScheduledAndInProgressDowntimesLatestStartFirst(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'ping', displayName: 'Ping');
        $inProgress = $this->insertDowntime($hostId, columns: ['start_time' => $this->now - 60, 'started' => 1, 'actual_start_time' => $this->now - 60]);
        $scheduled = $this->insertDowntime($hostId, $serviceId, ['start_time' => $this->now + 60]);
        $this->insertDowntime($hostId, columns: ['start_time' => $this->now - 600, 'end_time' => $this->now - 60]);
        $this->insertDowntime($hostId, columns: ['start_time' => $this->now + 120, 'cancelled' => 1, 'deletion_time' => $this->now - 10]);
        $this->login();

        $body = $this->request('GET', self::URI, ['query' => ['host_name' => ['lk' => $this->tag]]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(2, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame([$scheduled, $inProgress], array_column($member, 'id'));
        self::assertSame(['scheduled', 'in_progress'], array_column($member, 'status'));
        self::assertSame("/api/monitoring/downtimes/{$inProgress}", $member[1]['@id']);
        self::assertEqualsCanonicalizing(
            ['@id', '@type', 'id', 'resource_type', 'host', 'author', 'comment', 'entry_time', 'start_time', 'end_time', 'actual_start_time', 'duration', 'fixed', 'status', 'is_recurrent', 'is_cancellable'],
            array_keys($member[1]),
        );
        Assert::isArray($member[0]['service']);
        self::assertSame(['id' => $serviceId, 'name' => 'Ping', 'description' => 'ping'], array_intersect_key($member[0]['service'], array_flip(['id', 'name', 'description'])));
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
    public function testARestrictedUserListsTheDowntimesItsAccessGroupsGrant(int $accessRight): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'ping');
        $granted = $this->insertDowntime($hostId);
        // the host row does not grant the downtimes of its services
        $this->insertDowntime($hostId, $serviceId);
        $user = $this->loginAsDowntimeUser($this->connection, $accessRight);
        $this->grantInAclCache($user['accessGroupId'], $hostId);

        self::assertSame([$granted], $this->ids(['host_name' => ['lk' => $this->tag]]));
    }

    public function testTheFiltersTheSortAndThePaginationCombine(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $pingId = $this->insertService($webId, 'ping', displayName: 'Ping');
        $diskId = $this->insertService($webId, 'disk', displayName: 'Disk');
        $now = $this->now;
        $hostDowntime = $this->insertDowntime($webId, columns: ['author' => 'amy', 'start_time' => $now + 100]);
        $pingAmy = $this->insertDowntime($webId, $pingId, ['author' => 'amy', 'comment_data' => 'Link down', 'start_time' => $now + 200, 'end_time' => $now + 900]);
        $diskBob = $this->insertDowntime($webId, $diskId, ['author' => 'bob', 'comment_data' => '[Downtime cycle #2]Disk full', 'start_time' => $now + 300]);
        $pingCat = $this->insertDowntime($webId, $pingId, ['author' => 'cat', 'comment_data' => 'Link flapping', 'start_time' => $now - 900, 'end_time' => $now - 60]);
        $this->login();

        $query = ['host_name' => ['lk' => $this->tag], 'type' => 'service', 'status' => 'scheduled,finished', 'sort' => ['author' => 'DESC']];
        self::assertSame([$pingCat, $diskBob, $pingAmy], $this->ids($query));
        self::assertSame([$diskBob, $pingAmy], $this->ids([...$query, 'status' => 'scheduled']));
        self::assertSame([$pingCat], $this->ids([...$query, 'status' => ' finished ']));
        self::assertSame([$diskBob], $this->ids([...$query, 'recurrent' => 'true']));
        self::assertSame([$pingCat, $pingAmy], $this->ids([...$query, 'recurrent' => 'false']));
        self::assertSame([$pingCat, $pingAmy], $this->ids([...$query, 'service_name' => ['lk' => 'pin']]));
        self::assertSame([$pingCat, $pingAmy], $this->ids([...$query, 'comment' => ['lk' => 'link']]));
        self::assertSame([$pingAmy], $this->ids([...$query, 'author' => ['lk' => 'my']]));
        self::assertSame([$diskBob], $this->ids([...$query, 'search' => 'full']));
        self::assertSame([$hostDowntime], $this->ids([...$query, 'type' => 'host']));
        self::assertSame([$pingAmy, $pingCat, $diskBob], $this->ids([...$query, 'sort' => ['service_name' => 'desc', 'author' => 'asc']]));
        self::assertSame([$pingCat, $pingAmy, $diskBob], $this->ids([...$query, 'sort' => ['end_time' => 'asc']]));
        self::assertSame([$pingCat, $pingAmy, $diskBob], $this->ids([...$query, 'sort' => ['start_time' => 'asc']]));

        $page = $this->request('GET', self::URI, ['query' => [...$query, 'page' => '2', 'itemsPerPage' => '2']])->toArray();
        self::assertSame(3, $page['totalItems']);
        Assert::isList($page['member']);
        self::assertSame([$pingAmy], array_column($page['member'], 'id'));
    }

    public function testTheTextFiltersTakeABackslashAndTheWildcardsLiterally(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $literal = $this->insertDowntime($hostId, columns: ['comment_data' => 'Clean C:\temp, 100% full', 'author' => 'ad\min']);
        // a backslash left as the LIKE escape character would match these too
        $this->insertDowntime($hostId, columns: ['comment_data' => 'Clean C:temp, 1000 full', 'author' => 'admin']);
        $this->login();

        $query = ['host_name' => ['lk' => $this->tag]];
        self::assertSame([$literal], $this->ids([...$query, 'comment' => ['lk' => 'C:\t']]));
        self::assertSame([$literal], $this->ids([...$query, 'comment' => ['lk' => '100%']]));
        self::assertSame([$literal], $this->ids([...$query, 'author' => ['lk' => 'd\m']]));
        self::assertSame([$literal], $this->ids([...$query, 'search' => 'C:\t']));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideBadParameters(): iterable
    {
        yield 'unknown resource type' => [['type' => 'meta']];

        yield 'unknown status' => [['status' => 'scheduled,expired']];

        yield 'empty status in the list' => [['status' => 'scheduled,']];

        yield 'status as a list' => [['status' => ['scheduled']]];

        yield 'recurrent not a boolean' => [['recurrent' => 'maybe']];

        yield 'host name without operator' => [['host_name' => 'web']];

        yield 'sort on an unknown field' => [['sort' => ['comment' => 'asc']]];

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
