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
 * The HTTP wiring of the downtime form's host group, service group and poller selectors: routes, access gates,
 * query parameters and the collection format. What each listing keeps is pinned by the repository's integration
 * test.
 */
final class ListDowntimeGroupChoicesProviderTest extends ApiTestCase
{
    use DowntimesApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/downtimes/';

    private Connection $connection;

    private int $pollerId;

    private int $hostId;

    private int $serviceId;

    /** every group and poller is named after it, and every listing filters on it */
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

        $this->tag = 'gdc' . bin2hex(random_bytes(4));
        $this->pollerId = $this->insertPoller();
        $this->realTimeConnection->update('instances', ['name' => "{$this->tag}-central"], ['instance_id' => $this->pollerId]);
        $this->hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $this->serviceId = $this->insertService($this->hostId, 'ping');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideSelectors(): iterable
    {
        yield 'host groups' => ['host-groups'];

        yield 'service groups' => ['service-groups'];

        yield 'pollers' => ['pollers'];
    }

    #[DataProvider('provideSelectors')]
    public function testItRequiresAuthentication(string $selector): void
    {
        $this->request('GET', self::URI . $selector);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{string, int|null, list<string>, string}>
     */
    public static function provideMissingRights(): iterable
    {
        foreach (['host-groups', 'pollers'] as $selector) {
            yield "{$selector} without the page" => [$selector, null, [self::SCHEDULE_HOST_DOWNTIMES], 'You are not allowed to schedule host downtimes'];

            yield "{$selector} with the page read-only" => [$selector, self::ACL_ACCESS_READ_ONLY, [self::SCHEDULE_HOST_DOWNTIMES], 'You are not allowed to schedule host downtimes'];

            yield "{$selector} without the host right" => [$selector, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_SERVICE_DOWNTIMES], 'You are not allowed to schedule host downtimes'];
        }

        yield 'service-groups without the page' => ['service-groups', null, [self::SCHEDULE_SERVICE_DOWNTIMES], 'You are not allowed to schedule service downtimes'];

        yield 'service-groups with the page read-only' => ['service-groups', self::ACL_ACCESS_READ_ONLY, [self::SCHEDULE_SERVICE_DOWNTIMES], 'You are not allowed to schedule service downtimes'];

        yield 'service-groups without the service right' => ['service-groups', self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES], 'You are not allowed to schedule service downtimes'];
    }

    /**
     * @param list<string> $actions
     */
    #[DataProvider('provideMissingRights')]
    public function testItIsForbiddenWithoutTheRights(string $selector, ?int $accessRight, array $actions, string $message): void
    {
        $this->loginAsDowntimeUser($this->connection, $accessRight, $actions);

        $response = $this->request('GET', self::URI . $selector);

        self::assertResponseStatusCodeSame(403);
        self::assertSame($message, $response->toArray(false)['message']);
    }

    public function testARestrictedUserIsOfferedTheHostGroupsItMaySeeHoldingAHostItMaySee(): void
    {
        $dbId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $grantedId = $this->insertHostGroup("{$this->tag}-linux", $this->hostId);
        $hiddenHostsId = $this->insertHostGroup("{$this->tag}-db-servers", $dbId);
        $this->insertHostGroup("{$this->tag}-hidden", $this->hostId);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES]);
        $this->grantAclResource($this->connection, $user['accessGroupId'], hostGroupIds: [$grantedId, $hiddenHostsId]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        $member = $this->member('host-groups');

        self::assertSame([['id' => $grantedId, 'name' => "{$this->tag}-linux"]], $this->withoutJsonLd($member));
        self::assertEqualsCanonicalizing(['@id', '@type', 'id', 'name'], array_keys($member[0]));
    }

    public function testARestrictedUserIsOfferedTheServiceGroupsItMaySeeHoldingAServiceItMaySee(): void
    {
        $grantedId = $this->insertServiceGroup("{$this->tag}-network", [$this->hostId, $this->serviceId]);
        $this->insertServiceGroup("{$this->tag}-hidden", [$this->hostId, $this->serviceId]);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_SERVICE_DOWNTIMES]);
        $this->grantAclResource($this->connection, $user['accessGroupId'], serviceGroupIds: [$grantedId]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);

        self::assertSame([['id' => $grantedId, 'name' => "{$this->tag}-network"]], $this->withoutJsonLd($this->member('service-groups')));
    }

    public function testARestrictedUserIsOfferedThePollersItMaySeeMonitoringAHostItMaySee(): void
    {
        $otherPollerId = $this->insertPoller();
        $this->realTimeConnection->update('instances', ['name' => "{$this->tag}-remote"], ['instance_id' => $otherPollerId]);
        $remoteHostId = $this->insertHost("{$this->tag}-remote-web", $otherPollerId);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES]);
        $this->grantAclResource($this->connection, $user['accessGroupId'], pollerIds: [$this->pollerId]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $this->grantInAclCache($user['accessGroupId'], $remoteHostId);

        self::assertSame([['id' => $this->pollerId, 'name' => "{$this->tag}-central"]], $this->withoutJsonLd($this->member('pollers')));
    }

    public function testTheNameFilterTheSortAndThePaginationCombine(): void
    {
        $aId = $this->insertHostGroup("{$this->tag}-a", $this->hostId);
        $bId = $this->insertHostGroup("{$this->tag}-b", $this->hostId);
        $cId = $this->insertHostGroup("{$this->tag}-c", $this->hostId);
        $this->login();

        $all = ['name' => ['lk' => $this->tag]];
        self::assertSame([$aId, $bId, $cId], $this->ids('host-groups', $all));
        self::assertSame([$cId, $bId, $aId], $this->ids('host-groups', [...$all, 'sort' => ['name' => 'desc']]));

        $page = $this->request('GET', self::URI . 'host-groups', ['query' => [...$all, 'page' => '2', 'itemsPerPage' => '2']])->toArray();
        self::assertSame(3, $page['totalItems']);
        Assert::isList($page['member']);
        self::assertSame([$cId], array_column($page['member'], 'id'));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function provideBadParameters(): iterable
    {
        foreach (['host-groups', 'service-groups', 'pollers'] as $selector) {
            yield "{$selector} name without operator" => [$selector, ['name' => 'web']];

            yield "{$selector} sort on an unknown field" => [$selector, ['sort' => ['id' => 'asc']]];
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('provideBadParameters')]
    public function testABadParameterIsABadRequest(string $selector, array $query): void
    {
        $this->login();

        $this->request('GET', self::URI . $selector, ['query' => $query]);

        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function member(string $selector): array
    {
        $body = $this->request('GET', self::URI . $selector, ['query' => ['name' => ['lk' => $this->tag]]])->toArray();
        self::assertResponseStatusCodeSame(200);

        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);

        /** @var list<array<string, mixed>> $member */
        return $member;
    }

    /**
     * @param list<array<string, mixed>> $member
     *
     * @return list<array<string, mixed>>
     */
    private function withoutJsonLd(array $member): array
    {
        return array_map(static fn (array $item): array => array_diff_key($item, ['@id' => true, '@type' => true]), $member);
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<int>
     */
    private function ids(string $selector, array $query): array
    {
        $body = $this->request('GET', self::URI . $selector, ['query' => $query])->toArray();
        self::assertResponseStatusCodeSame(200);

        /** @var list<array{id: int}> $member */
        $member = $body['member'];

        return array_column($member, 'id');
    }
}
