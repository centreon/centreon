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

namespace Tests\App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeId;
use App\Monitoring\Domain\Model\Downtime\DowntimeStatusEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Domain\Repository\Criteria\DowntimeCriteria;
use App\Monitoring\Infrastructure\Dbal\DbalDowntimeRepository;
use App\Monitoring\Infrastructure\Dbal\DowntimeTransformer;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeRows;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DbalDowntimeRepositoryTest extends KernelTestCase
{
    use InsertsRealTimeRows;
    private const ACCESS_GROUP_ID = 1_000_001;
    private const OTHER_ACCESS_GROUP_ID = 1_000_002;

    private DbalDowntimeRepository $repository;

    private FakeResourceAccessRepository $resourceAccess;

    private int $now;

    private int $pollerId;

    /** every host is named after it, and every listing filters on it: rows other tests leave never show up */
    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $connection;

        $this->now = time();
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(self::ACCESS_GROUP_ID)], AccessGroupId::class);

        $this->repository = new DbalDowntimeRepository(
            $connection,
            new DowntimeTransformer(),
            new AccessScopeResolver($this->resourceAccess),
        );

        $this->pollerId = $this->insertPoller();
        $this->tag = 'dtm' . bin2hex(random_bytes(4));
    }

    public function testFindOneReadsAServiceDowntime(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'meta_3', displayName: 'Total traffic');
        $downtimeId = $this->insertDowntime($hostId, $serviceId, [
            'internal_id' => 81,
            'author' => 'jdoe',
            'comment_data' => 'Disk replacement',
            'entry_time' => 1_700_000_123,
            'start_time' => $this->now - 600,
            'end_time' => $this->now + 3000,
            'actual_start_time' => $this->now - 500,
            'duration' => 1800,
            'fixed' => 0,
            'started' => 1,
        ]);

        $downtime = $this->repository->findOne(new DowntimeId($downtimeId), TestActingUsers::unrestricted());

        self::assertInstanceOf(Downtime::class, $downtime);
        self::assertSame($downtimeId, $downtime->id()->value);
        self::assertSame(81, $downtime->internalId);
        self::assertEquals(new MonitoredResourceId($hostId, $serviceId), $downtime->resource->id);
        self::assertSame("{$this->tag}-web", $downtime->resource->hostName);
        self::assertSame('meta_3', $downtime->resource->serviceDescription);
        self::assertSame('Total traffic', $downtime->resource->serviceDisplayName);
        self::assertSame($this->pollerId, $downtime->resource->pollerId);
        self::assertSame($this->pollerId, $downtime->pollerId);
        self::assertSame('jdoe', $downtime->author);
        self::assertSame('Disk replacement', $downtime->comment);
        self::assertSame(1_700_000_123, $downtime->entryTime?->getTimestamp());
        self::assertSame($this->now - 600, $downtime->startTime?->getTimestamp());
        self::assertSame($this->now + 3000, $downtime->endTime?->getTimestamp());
        self::assertSame($this->now - 500, $downtime->actualStartTime?->getTimestamp());
        self::assertNull($downtime->actualEndTime);
        self::assertNull($downtime->deletionTime);
        self::assertSame(1800, $downtime->duration);
        self::assertFalse($downtime->fixed);
        self::assertTrue($downtime->started);
        self::assertFalse($downtime->cancelled);
    }

    public function testAHostDowntimeIsStoredWithAServiceIdOfZero(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $downtimeId = $this->insertDowntime($hostId);

        $downtime = $this->repository->findOne(new DowntimeId($downtimeId), TestActingUsers::unrestricted());

        self::assertInstanceOf(Downtime::class, $downtime);
        self::assertTrue($downtime->isOnHost());
        self::assertEquals(new MonitoredResourceId($hostId), $downtime->resource->id);
    }

    public function testTheDowntimesOfADeletedPollerAreStillReadWithoutPoller(): void
    {
        // history: they are listed, but no engine holds them any more
        $otherPollerId = $this->insertPoller();
        $deletedPollerId = $this->insertPoller();
        // a deleted poller keeps its row, flagged deleted
        $this->realTimeConnection->update('instances', ['deleted' => 1], ['instance_id' => $deletedPollerId]);
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $flaggedId = $this->insertDowntime($hostId, columns: ['instance_id' => $deletedPollerId, 'start_time' => $this->now + 300]);
        $clearedId = $this->insertDowntime($hostId, columns: ['instance_id' => null, 'start_time' => $this->now + 200]);
        $heldId = $this->insertDowntime($hostId, columns: ['instance_id' => $otherPollerId, 'start_time' => $this->now + 100]);

        foreach ([$flaggedId, $clearedId] as $downtimeId) {
            $downtime = $this->repository->findOne(new DowntimeId($downtimeId), TestActingUsers::unrestricted());
            self::assertInstanceOf(Downtime::class, $downtime);
            self::assertNull($downtime->pollerId);
            self::assertSame($this->pollerId, $downtime->resource->pollerId);
        }
        // a downtime held by another poller than its host's keeps it
        self::assertSame($otherPollerId, $this->repository->findOne(new DowntimeId($heldId), TestActingUsers::unrestricted())?->pollerId);
        self::assertSame([$flaggedId, $clearedId, $heldId], $this->listedIds(DowntimeCriteria::forActor(TestActingUsers::unrestricted())));
    }

    public function testTheTimesTheBrokerDidNotStoreAreReadAsUnset(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $downtimeId = $this->insertDowntime($hostId, columns: ['entry_time' => null, 'start_time' => 0, 'end_time' => null]);

        $downtime = $this->repository->findOne(new DowntimeId($downtimeId), TestActingUsers::unrestricted());

        self::assertInstanceOf(Downtime::class, $downtime);
        self::assertNull($downtime->entryTime);
        self::assertNull($downtime->startTime);
        self::assertNull($downtime->endTime);
    }

    public function testTheDowntimesOfWhatIsNoLongerMonitoredAreHidden(): void
    {
        $disabledHostId = $this->insertHost("{$this->tag}-disabled", $this->pollerId, enabled: false);
        $serviceOfDisabledHostId = $this->insertService($disabledHostId, 'ping');
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $disabledServiceId = $this->insertService($hostId, 'disk', enabled: false);
        $hidden = [
            $this->insertDowntime($disabledHostId),
            $this->insertDowntime($disabledHostId, $serviceOfDisabledHostId),
            $this->insertDowntime($hostId, $disabledServiceId),
            // the broker may keep the downtime of a service it no longer knows
            $this->insertDowntime($hostId, random_int(100_000_000, 2_000_000_000)),
        ];
        $visible = $this->insertDowntime($hostId);

        foreach ($hidden as $downtimeId) {
            self::assertNull($this->repository->findOne(new DowntimeId($downtimeId), TestActingUsers::unrestricted()));
        }
        self::assertSame([$visible], $this->listedIds(DowntimeCriteria::forActor(TestActingUsers::unrestricted())));
    }

    public function testARestrictedActorReadsTheDowntimesOfWhatItsAccessGroupsGrant(): void
    {
        $hostId = $this->insertHost("{$this->tag}-a", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'ping');
        $otherServiceId = $this->insertService($hostId, 'disk');
        $otherHostId = $this->insertHost("{$this->tag}-b", $this->pollerId);
        $hostDowntime = $this->insertDowntime($hostId, columns: ['start_time' => $this->now + 400]);
        $serviceDowntime = $this->insertDowntime($hostId, $serviceId, ['start_time' => $this->now + 300]);
        $otherServiceDowntime = $this->insertDowntime($hostId, $otherServiceId, ['start_time' => $this->now + 200]);
        $otherHostDowntime = $this->insertDowntime($otherHostId, columns: ['start_time' => $this->now + 100]);

        // the host is granted by its row without a service, one service by its own row
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId, $serviceId);
        // what another Access Group grants stays hidden
        $this->grantInAclCache(self::OTHER_ACCESS_GROUP_ID, $hostId, $otherServiceId);
        $this->grantInAclCache(self::OTHER_ACCESS_GROUP_ID, $otherHostId);

        $actor = TestActingUsers::restricted(7);
        self::assertSame([$hostDowntime, $serviceDowntime], $this->listedIds(DowntimeCriteria::forActor($actor)));
        self::assertInstanceOf(Downtime::class, $this->repository->findOne(new DowntimeId($serviceDowntime), $actor));
        self::assertNull($this->repository->findOne(new DowntimeId($otherServiceDowntime), $actor));
        self::assertNull($this->repository->findOne(new DowntimeId($otherHostDowntime), $actor));

        self::assertSame(
            [$hostDowntime, $serviceDowntime, $otherServiceDowntime, $otherHostDowntime],
            $this->listedIds(DowntimeCriteria::forActor(TestActingUsers::unrestricted())),
        );
    }

    public function testAHostRowDoesNotGrantTheDowntimesOfItsServicesNorAServiceRowThoseOfItsHost(): void
    {
        $hostId = $this->insertHost("{$this->tag}-a", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'ping');
        $hostDowntime = $this->insertDowntime($hostId);
        $serviceDowntime = $this->insertDowntime($hostId, $serviceId);
        $otherHostId = $this->insertHost("{$this->tag}-b", $this->pollerId);
        $otherServiceId = $this->insertService($otherHostId, 'ping');
        $otherServiceDowntime = $this->insertDowntime($otherHostId, $otherServiceId);

        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId, $serviceId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $otherHostId);

        $actor = TestActingUsers::restricted(7);
        self::assertNull($this->repository->findOne(new DowntimeId($hostDowntime), $actor));
        self::assertNull($this->repository->findOne(new DowntimeId($otherServiceDowntime), $actor));
        self::assertSame([$serviceDowntime], $this->listedIds(DowntimeCriteria::forActor($actor)));
    }

    public function testAnActorWithoutAccessGroupReadsNothing(): void
    {
        $hostId = $this->insertHost("{$this->tag}-a", $this->pollerId);
        $downtimeId = $this->insertDowntime($hostId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId);
        $this->resourceAccess->activeAccessGroupIds = new Collection([], AccessGroupId::class);

        $actor = TestActingUsers::restricted(7);
        self::assertNull($this->repository->findOne(new DowntimeId($downtimeId), $actor));
        self::assertSame([], $this->listedIds(DowntimeCriteria::forActor($actor)));

        $page = $this->repository->findAll($this->taggedCriteria($actor)->withPagination(new Pagination(1, 10)));
        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(0, $page->getTotalItems());
    }

    public function testEachDowntimeIsListedUnderTheStatusTheDomainGivesIt(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $expected = [];
        $labels = [];
        foreach ($this->statusFixtures() as $label => [$columns, $status]) {
            $downtimeId = $this->insertDowntime($hostId, columns: $columns);
            $labels[$downtimeId] = $label;
            $expected[$status->value][] = $downtimeId;
        }

        $now = new \DateTimeImmutable('@' . $this->now);
        $everyStatus = [];
        foreach (DowntimeStatusEnum::cases() as $status) {
            $listed = $this->repository->findAll($this->taggedCriteria(TestActingUsers::unrestricted())->withStatuses([$status], $this->readAt()));
            $ids = [];
            foreach ($listed as $downtime) {
                // the SQL filter and the domain agree on every row
                self::assertSame($status, $downtime->statusAt($now), $labels[$downtime->id()->value]);
                $ids[] = $downtime->id()->value;
            }

            sort($ids);
            self::assertSame($expected[$status->value], $ids, $status->value);
            $everyStatus = [...$everyStatus, ...$ids];
        }

        // and every row lands in exactly one status
        sort($everyStatus);
        self::assertSame(array_keys($labels), $everyStatus);
    }

    public function testStatusesCombine(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $scheduled = $this->insertDowntime($hostId, columns: ['start_time' => $this->now + 300]);
        $inProgress = $this->insertDowntime($hostId, columns: ['start_time' => $this->now - 300, 'started' => 1]);
        $finished = $this->insertDowntime($hostId, columns: ['start_time' => $this->now - 600, 'end_time' => $this->now - 60]);
        $cancelled = $this->insertDowntime($hostId, columns: ['start_time' => $this->now - 900, 'cancelled' => 1]);

        $criteria = $this->taggedCriteria(TestActingUsers::unrestricted())->withSort('start_time', SortDirectionEnum::DESC);
        self::assertSame([$scheduled, $inProgress], $this->idsOf($this->repository->findAll($criteria->withStatuses([DowntimeStatusEnum::Scheduled, DowntimeStatusEnum::InProgress], $this->readAt()))));
        self::assertSame([$finished, $cancelled], $this->idsOf($this->repository->findAll($criteria->withStatuses([DowntimeStatusEnum::Finished, DowntimeStatusEnum::Cancelled], $this->readAt()))));
        self::assertSame([$scheduled, $inProgress, $finished, $cancelled], $this->idsOf($this->repository->findAll($criteria->withStatuses(DowntimeStatusEnum::cases(), $this->readAt()))));
        // without a status filter, the history is listed too
        self::assertSame([$scheduled, $inProgress, $finished, $cancelled], $this->idsOf($this->repository->findAll($criteria)));
        // the end time bound of the active statuses does not drop a cancelled or finished downtime of an old window
        $stale = $this->insertDowntime($hostId, columns: ['start_time' => $this->now - 3 * Downtime::STALE_AFTER, 'end_time' => $this->now - 2 * Downtime::STALE_AFTER, 'started' => 1]);
        self::assertSame([$scheduled, $inProgress], $this->idsOf($this->repository->findAll($criteria->withStatuses([DowntimeStatusEnum::Scheduled, DowntimeStatusEnum::InProgress], $this->readAt()))));
        self::assertSame([$finished, $cancelled, $stale], $this->idsOf($this->repository->findAll($criteria->withStatuses([DowntimeStatusEnum::Finished, DowntimeStatusEnum::Cancelled], $this->readAt()))));
        self::assertSame([$scheduled, $inProgress, $finished, $stale], $this->idsOf($this->repository->findAll($criteria->withStatuses([DowntimeStatusEnum::Scheduled, DowntimeStatusEnum::InProgress, DowntimeStatusEnum::Finished], $this->readAt()))));
    }

    /**
     * @return iterable<string, array{bool, list<string>}>
     */
    public static function provideRecurrence(): iterable
    {
        yield 'recurrent' => [true, ['cycle']];

        yield 'not recurrent' => [false, ['user', 'none', 'elsewhere', 'lowercase']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideRecurrence')]
    public function testTheRecurrentFilterAgreesWithTheDomain(bool $recurrent, array $expected): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $downtimes = [
            $this->insertDowntime($hostId, columns: ['comment_data' => '[Downtime cycle #12]Weekly backup', 'start_time' => $this->now + 500]) => 'cycle',
            $this->insertDowntime($hostId, columns: ['comment_data' => 'Disk replacement', 'start_time' => $this->now + 400]) => 'user',
            $this->insertDowntime($hostId, columns: ['comment_data' => null, 'start_time' => $this->now + 300]) => 'none',
            $this->insertDowntime($hostId, columns: ['comment_data' => 'See [Downtime cycle #12]', 'start_time' => $this->now + 200]) => 'elsewhere',
            // the column's collation ignores case: the filter must not
            $this->insertDowntime($hostId, columns: ['comment_data' => '[downtime cycle #12]Weekly backup', 'start_time' => $this->now + 100]) => 'lowercase',
        ];

        $listed = $this->repository->findAll($this->taggedCriteria(TestActingUsers::unrestricted())->withSort('start_time', SortDirectionEnum::DESC)->withRecurrent($recurrent));

        $labels = [];
        foreach ($listed as $downtime) {
            self::assertSame($recurrent, $downtime->isRecurrent());
            $labels[] = $downtimes[$downtime->id()->value];
        }
        self::assertSame($expected, $labels);
    }

    /**
     * @return iterable<string, array{\Closure(DowntimeCriteria, string): DowntimeCriteria, list<string>}>
     */
    public static function provideFilters(): iterable
    {
        yield 'search in a host name' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withSearch('-db'), ['db host', 'db service']];

        yield 'search in a service name' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withSearch('Total'), ['web service']];

        yield 'search in an author' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withSearch('night'), ['db host']];

        yield 'search in a comment' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withSearch('fan'), ['db service']];

        yield 'host name' => [static fn (DowntimeCriteria $criteria, string $tag): DowntimeCriteria => $criteria->withHostName("{$tag}-web"), ['web host', 'web service']];

        yield 'service name is the display name' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withServiceName('traffic'), ['web service']];

        yield 'service name is the description of a meta service' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withServiceName('meta_'), ['web service']];

        yield 'service name is the description of a service without display name' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withServiceName('hardware'), ['db service']];

        yield 'author' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withAuthor('jdo'), ['web host', 'web service']];

        yield 'comment' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withComment('replacement'), ['web host']];

        yield 'host downtimes' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withResourceType(MonitoredResourceTypeEnum::Host), ['web host', 'db host']];

        yield 'service downtimes' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withResourceType(MonitoredResourceTypeEnum::Service), ['web service', 'db service']];

        yield 'a percent sign is taken literally' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withComment('100%'), ['web service']];

        yield 'an underscore is taken literally' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withComment('a_b'), ['db host']];

        yield 'filters combine' => [static fn (DowntimeCriteria $criteria): DowntimeCriteria => $criteria->withAuthor('jdoe')->withResourceType(MonitoredResourceTypeEnum::Service), ['web service']];
    }

    /**
     * @param \Closure(DowntimeCriteria, string): DowntimeCriteria $filter given the tag every host name holds
     * @param list<string> $expected the downtimes kept, latest start first
     */
    #[DataProvider('provideFilters')]
    public function testTheFilters(\Closure $filter, array $expected): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $trafficId = $this->insertService($webId, 'meta_3', displayName: 'Total traffic');
        $dbId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $fanId = $this->insertService($dbId, 'hardware', displayName: '');
        $downtimes = [
            $this->insertDowntime($webId, columns: ['author' => 'jdoe', 'comment_data' => 'Disk replacement', 'start_time' => $this->now + 400]) => 'web host',
            $this->insertDowntime($webId, $trafficId, ['author' => 'jdoe', 'comment_data' => 'Link at 100%', 'start_time' => $this->now + 300]) => 'web service',
            $this->insertDowntime($dbId, columns: ['author' => 'night-shift', 'comment_data' => 'Index a_b rebuilt', 'start_time' => $this->now + 200]) => 'db host',
            $this->insertDowntime($dbId, $fanId, ['author' => 'admin', 'comment_data' => 'Fan 1000 rpm, axb', 'start_time' => $this->now + 100]) => 'db service',
        ];

        $criteria = $filter($this->taggedCriteria(TestActingUsers::unrestricted())->withSort('start_time', SortDirectionEnum::DESC), $this->tag);
        $ids = $this->idsOf($this->repository->findAll($criteria));

        self::assertSame($expected, array_map(static fn (int $id): string => $downtimes[$id], $ids));
    }

    /**
     * @return iterable<string, array{string, SortDirectionEnum, list<string>}>
     */
    public static function provideSorts(): iterable
    {
        yield 'start time descending' => ['start_time', SortDirectionEnum::DESC, ['b', 'a', 'd', 'c']];

        yield 'start time ascending' => ['start_time', SortDirectionEnum::ASC, ['c', 'd', 'a', 'b']];

        yield 'end time ascending' => ['end_time', SortDirectionEnum::ASC, ['d', 'c', 'b', 'a']];

        yield 'entry time descending' => ['entry_time', SortDirectionEnum::DESC, ['a', 'c', 'b', 'd']];

        // equal names fall back to the most recently stored first
        yield 'host name' => ['host_name', SortDirectionEnum::ASC, ['b', 'a', 'd', 'c']];

        // host downtimes, without service name, come first
        yield 'service name' => ['service_name', SortDirectionEnum::ASC, ['c', 'b', 'a', 'd']];

        yield 'author' => ['author', SortDirectionEnum::DESC, ['c', 'd', 'b', 'a']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideSorts')]
    public function testTheSorts(string $field, SortDirectionEnum $direction, array $expected): void
    {
        $alphaId = $this->insertHost("{$this->tag}-alpha", $this->pollerId);
        $betaId = $this->insertHost("{$this->tag}-beta", $this->pollerId);
        // the broker gives every service a display name, its description unless set otherwise
        $pingId = $this->insertService($alphaId, 'ping', displayName: 'ping');
        $zabbixId = $this->insertService($betaId, 'zz', displayName: 'Zabbix');
        $now = $this->now;
        $downtimes = [
            $this->insertDowntime($alphaId, $pingId, ['author' => 'amy', 'start_time' => $now + 300, 'end_time' => $now + 4000, 'entry_time' => 1_700_000_004]) => 'a',
            $this->insertDowntime($alphaId, $pingId, ['author' => 'bob', 'start_time' => $now + 400, 'end_time' => $now + 3000, 'entry_time' => 1_700_000_002]) => 'b',
            $this->insertDowntime($betaId, columns: ['author' => 'dan', 'start_time' => $now + 100, 'end_time' => $now + 2000, 'entry_time' => 1_700_000_003]) => 'c',
            $this->insertDowntime($betaId, $zabbixId, ['author' => 'cat', 'start_time' => $now + 200, 'end_time' => $now + 1000, 'entry_time' => 1_700_000_001]) => 'd',
        ];

        $ids = $this->listedIds($this->taggedCriteria(TestActingUsers::unrestricted())->withSort($field, $direction));

        self::assertSame($expected, array_map(static fn (int $id): string => $downtimes[$id], $ids));
    }

    public function testAPageHoldsItsShareOfTheDowntimesAndCountsThemAll(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $ids = [];
        foreach ([1, 2, 3, 4, 5] as $minute) {
            $ids[] = $this->insertDowntime($hostId, columns: ['start_time' => $this->now + 60 * $minute]);
        }

        $page = $this->repository->findAll(
            $this->taggedCriteria(TestActingUsers::unrestricted())->withSort('start_time', SortDirectionEnum::DESC)->withPagination(new Pagination(2, 2)),
        );

        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(5, $page->getTotalItems());
        self::assertSame(2, $page->getCurrentPage());
        self::assertSame(2, $page->getItemsPerPage());
        self::assertSame([$ids[2], $ids[1]], $this->idsOf($page));
    }

    public function testWithoutPaginationEveryDowntimeIsListedAndCounted(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $this->insertDowntime($hostId);
        $this->insertDowntime($hostId);
        $this->insertDowntime($hostId);

        $downtimes = $this->repository->findAll($this->taggedCriteria(TestActingUsers::unrestricted()));

        self::assertNotInstanceOf(Paginator::class, $downtimes);
        self::assertCount(3, $downtimes);
    }

    /**
     * Every way the broker leaves a row, each with the status the domain gives it.
     *
     * @return array<string, array{array<string, int|null>, DowntimeStatusEnum}>
     */
    private function statusFixtures(): array
    {
        $now = $this->now;

        return [
            'window ahead' => [['start_time' => $now + 60, 'end_time' => $now + 120], DowntimeStatusEnum::Scheduled],
            'flexible, waiting in its open window' => [['start_time' => $now - 60, 'end_time' => $now + 120, 'fixed' => 0], DowntimeStatusEnum::Scheduled],
            'flags left unset' => [['start_time' => $now + 60, 'end_time' => $now + 120, 'started' => null, 'cancelled' => null, 'actual_end_time' => 0, 'deletion_time' => 0], DowntimeStatusEnum::Scheduled],
            'started' => [['start_time' => $now - 60, 'end_time' => $now + 120, 'started' => 1, 'actual_start_time' => $now - 60], DowntimeStatusEnum::InProgress],
            'flexible, started, past its window' => [['start_time' => $now - 600, 'end_time' => $now - 60, 'fixed' => 0, 'started' => 1, 'actual_start_time' => $now - 120], DowntimeStatusEnum::InProgress],
            'started, window ended just inside the stale delay' => [['start_time' => $now - Downtime::STALE_AFTER - 600, 'end_time' => $now - Downtime::STALE_AFTER + 1, 'started' => 1], DowntimeStatusEnum::InProgress],
            'started, window ended at the stale delay' => [['start_time' => $now - Downtime::STALE_AFTER - 600, 'end_time' => $now - Downtime::STALE_AFTER, 'started' => 1], DowntimeStatusEnum::Finished],
            'started, window ended long ago' => [['start_time' => 1_000_000_000, 'end_time' => 1_000_003_600, 'started' => 1], DowntimeStatusEnum::Finished],
            'started, no end time' => [['start_time' => null, 'end_time' => null, 'started' => 1], DowntimeStatusEnum::Finished],
            'never started, window closing now' => [['start_time' => $now - 60, 'end_time' => $now], DowntimeStatusEnum::Finished],
            'never started, window closed' => [['start_time' => $now - 600, 'end_time' => $now - 60], DowntimeStatusEnum::Finished],
            'no end time' => [['start_time' => null, 'end_time' => null], DowntimeStatusEnum::Finished],
            'end time of zero' => [['start_time' => 0, 'end_time' => 0], DowntimeStatusEnum::Finished],
            'started, end time of zero' => [['start_time' => 0, 'end_time' => 0, 'started' => 1], DowntimeStatusEnum::Finished],
            'ended' => [['start_time' => $now - 600, 'end_time' => $now - 60, 'started' => 1, 'actual_start_time' => $now - 600, 'actual_end_time' => $now - 60], DowntimeStatusEnum::Finished],
            'ended early, window still open' => [['start_time' => $now - 600, 'end_time' => $now + 600, 'started' => 1, 'actual_end_time' => $now - 60], DowntimeStatusEnum::Finished],
            'deleted before it started' => [['start_time' => $now + 60, 'end_time' => $now + 120, 'deletion_time' => $now - 60], DowntimeStatusEnum::Finished],
            'cancelled before it started' => [['start_time' => $now + 60, 'end_time' => $now + 120, 'cancelled' => 1, 'deletion_time' => $now - 60], DowntimeStatusEnum::Cancelled],
            'cancelled while in progress' => [['start_time' => $now - 600, 'end_time' => $now + 600, 'started' => 1, 'cancelled' => 1, 'actual_end_time' => $now - 60], DowntimeStatusEnum::Cancelled],
        ];
    }

    private function taggedCriteria(ActingUser $actor): DowntimeCriteria
    {
        return DowntimeCriteria::forActor($actor)->withHostName($this->tag);
    }

    /**
     * @return list<int> the ids of the downtimes listed among the hosts of this test, latest start first unless
     *                   sorted otherwise
     */
    private function listedIds(DowntimeCriteria $criteria): array
    {
        if ($criteria->getSort() === []) {
            $criteria = $criteria->withSort('start_time', SortDirectionEnum::DESC);
        }

        return $this->idsOf($this->repository->findAll($criteria->withHostName($this->tag)));
    }

    /**
     * @param iterable<Downtime> $downtimes
     *
     * @return list<int>
     */
    private function idsOf(iterable $downtimes): array
    {
        $ids = [];
        foreach ($downtimes as $downtime) {
            $ids[] = $downtime->id()->value;
        }

        return $ids;
    }

    private function readAt(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@' . $this->now);
    }
}
