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

use App\Monitoring\Domain\Model\HostGroupHealth\HostColorEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\HostCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostStatusEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\ProblemCount;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblemStatusEnum;
use App\Monitoring\Domain\Repository\Criteria\HostGroupHealthCriteria;
use App\Monitoring\Infrastructure\Dbal\DbalHostGroupHealthRepository;
use App\Monitoring\Infrastructure\Dbal\HostGroupHealthTransformer;
use App\Monitoring\Infrastructure\Dbal\HostHealthTransformer;
use App\Monitoring\Infrastructure\Dbal\ServiceProblemTransformer;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeResources;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DbalHostGroupHealthRepositoryTest extends KernelTestCase
{
    use InsertsRealTimeResources;
    private const ACCESS_GROUP_ID = 1_000_001;
    private const HOST_CATEGORY_TAG = 3;

    private DbalHostGroupHealthRepository $repository;

    private FakeResourceAccessRepository $resourceAccess;

    private int $pollerId;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock(new \DateTimeImmutable('2026-12-20T10:00:00+00:00'));
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->configurationConnection = $connection;
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(self::ACCESS_GROUP_ID)], AccessGroupId::class);

        $this->repository = new DbalHostGroupHealthRepository(
            $connection,
            $realTimeConnection,
            new AccessScopeResolver($this->resourceAccess),
            new HostGroupHealthTransformer(new HostHealthTransformer()),
            new ServiceProblemTransformer(),
            $this->clock,
        );

        $this->pollerId = $this->insertPoller();
    }

    public function testItReadsTheRequestedGroupsByNameWithTheirHostsAndServiceCounts(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $this->insertService($webId, 'Ping', status: 0);
        $this->insertService($webId, 'Load', status: 0);
        $this->insertService($webId, 'Swap', status: 4);
        $this->insertService($webId, 'Never checked', status: null);
        $this->insertService($webId, 'Cpu', status: 1);
        $this->insertService($webId, 'Memory', status: 1, acknowledged: true);
        $this->insertService($webId, 'Disk', status: 2);
        $this->insertService($webId, 'Http', status: 2, inDowntime: true);
        $this->insertService($webId, 'Ntp', status: 3, acknowledged: true);
        $this->insertService($webId, 'Disabled', status: 2, enabled: false);
        $dbId = $this->insertHost('z-down', $this->pollerId, status: 1, acknowledged: true, inDowntime: true);
        $linuxId = $this->insertHostGroup('Linux', $webId, $dbId);
        $unrequestedId = $this->insertHostGroup('Unrequested', $webId);

        $groups = $this->find(TestActingUsers::unrestricted(), [$linuxId, 999_999_999]);

        self::assertSame(['Linux'], $this->names($groups));
        self::assertNotContains($unrequestedId, array_map(static fn (HostGroupHealth $group): int => $group->hostGroupId->value, $groups));

        $linux = $groups[0];
        self::assertSame($linuxId, $linux->hostGroupId->value);
        self::assertEquals(new HostCounts(critical: 2, warning: 0, unknown: 0, pending: 0, okCount: 0), $linux->hostCounts);
        // a host down comes first, whatever its services, though it sorts last by name
        self::assertSame(['z-down', 'web-01'], $this->hostNames($linux));
        $db = $this->hosts($linux)[0];
        self::assertSame(HostStatusEnum::Down, $db->status);
        self::assertTrue($db->isAcknowledged);
        self::assertTrue($db->isInDowntime);
        self::assertEquals(ServiceCounts::none(), $db->services);
        self::assertCount(0, $db->problems);

        $web = $this->hosts($linux)[1];
        self::assertSame($webId, $web->hostId->value);
        self::assertEquals(
            new ServiceCounts(
                okCount: 2,
                pending: 2,
                warning: new ProblemCount(unhandled: 1, handled: 1),
                critical: new ProblemCount(unhandled: 1, handled: 1),
                unknown: new ProblemCount(unhandled: 0, handled: 1),
            ),
            $web->services,
        );
        // the most severe first, an unhandled problem before a handled one of the same status
        self::assertEquals(
            [
                new ServiceProblem('Disk', ServiceProblemStatusEnum::Critical, false, false),
                new ServiceProblem('Http', ServiceProblemStatusEnum::Critical, false, true),
                new ServiceProblem('Cpu', ServiceProblemStatusEnum::Warning, false, false),
                new ServiceProblem('Memory', ServiceProblemStatusEnum::Warning, true, false),
                new ServiceProblem('Ntp', ServiceProblemStatusEnum::Unknown, true, false),
            ],
            $web->problems->toArray(),
        );
    }

    public function testItListsAtMostFiveServicesInProblemAndCountsThemAll(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        foreach (['a', 'b', 'c', 'd', 'e', 'f'] as $name) {
            $this->insertService($webId, "Warning {$name}", status: 1);
        }
        $this->insertService($webId, 'Critical', status: 2);
        $groupId = $this->insertHostGroup('Linux', $webId);

        $web = $this->hosts($this->find(TestActingUsers::unrestricted(), [$groupId])[0])[0];

        self::assertSame(
            ['Critical', 'Warning a', 'Warning b', 'Warning c', 'Warning d'],
            array_map(static fn (ServiceProblem $problem): string => $problem->name, $web->problems->toArray()),
        );
        self::assertSame(6, $web->services->warning->unhandled);
    }

    public function testAGroupWithoutHostIsReadWithNone(): void
    {
        $emptyId = $this->insertHostGroup('Empty');

        $groups = $this->find(TestActingUsers::unrestricted(), [$emptyId]);

        self::assertSame(['Empty'], $this->names($groups));
        self::assertSame(0, $groups[0]->totalHosts());
        self::assertCount(0, $groups[0]->hosts);
    }

    public function testItLeavesOutDisabledAndModuleHostsAndListsAHostInEachOfItsGroups(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $disabledId = $this->insertHost('old-01', $this->pollerId, enabled: false);
        $moduleId = $this->insertHost('_Module_Meta', $this->pollerId);
        $linuxId = $this->insertHostGroup('Linux', $webId, $disabledId, $moduleId);
        $webGroupId = $this->insertHostGroup('Web', $webId);

        $groups = $this->find(TestActingUsers::unrestricted(), [$linuxId, $webGroupId]);

        self::assertSame(['Linux', 'Web'], $this->names($groups));
        self::assertSame(['web-01'], $this->hostNames($groups[0]));
        self::assertSame(1, $groups[0]->totalHosts());
        self::assertSame(['web-01'], $this->hostNames($groups[1]));
    }

    public function testOnlyTheHostGroupTagsCount(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $dbId = $this->insertHost('db-01', $this->pollerId);
        $groupId = $this->insertHostGroup('Linux', $webId);
        // a host category of the same id is another tag
        $this->tag(self::HOST_CATEGORY_TAG, $groupId, 'Databases', $dbId);

        self::assertSame(['web-01'], $this->hostNames($this->find(TestActingUsers::unrestricted(), [$groupId])[0]));
    }

    public function testItRanksTheHostsTheMostSevereFirstWhenHandledProblemsCount(): void
    {
        $groupId = $this->insertRankingFixtures();

        $all = $this->find(TestActingUsers::unrestricted(), [$groupId]);
        self::assertSame(
            ['f-unreachable', 'e-critical-handled', 'd-warning', 'c-unknown', 'b-pending', 'a-ok'],
            $this->hostNames($all[0]),
        );
        self::assertSame(HostStatusEnum::Pending, $this->hosts($all[0])[4]->status);
        self::assertEquals(new HostCounts(critical: 2, warning: 1, unknown: 1, pending: 1, okCount: 1), $all[0]->hostCounts);
        self::assertSame(
            [
                ['f-unreachable', HostColorEnum::Critical, true, 0],
                ['e-critical-handled', HostColorEnum::Critical, false, 1],
                ['d-warning', HostColorEnum::Warning, false, 1],
                ['c-unknown', HostColorEnum::Unknown, false, 1],
                ['b-pending', HostColorEnum::Pending, false, 0],
                ['a-ok', HostColorEnum::Ok, false, 0],
            ],
            $this->colors($all[0]),
        );
    }

    public function testItRanksTheHostsTheMostSevereFirstWhenHandledProblemsAreIgnored(): void
    {
        $groupId = $this->insertRankingFixtures();

        $all = $this->find(TestActingUsers::unrestricted(), [$groupId], ignoreHandledProblems: true);

        // the acknowledged critical no longer counts: that host is ok
        self::assertSame(
            ['f-unreachable', 'd-warning', 'c-unknown', 'b-pending', 'a-ok', 'e-critical-handled'],
            $this->hostNames($all[0]),
        );
        self::assertEquals(new HostCounts(critical: 1, warning: 1, unknown: 1, pending: 1, okCount: 2), $all[0]->hostCounts);
        self::assertSame(['e-critical-handled', HostColorEnum::Ok, false, 0], $this->colors($all[0])[5]);
    }

    public function testAHostDownAndHandledIsOkWhenHandledProblemsAreIgnored(): void
    {
        $downId = $this->insertHost('down-acknowledged', $this->pollerId, status: 1, acknowledged: true);
        $groupId = $this->insertHostGroup('Linux', $downId);

        $group = $this->find(TestActingUsers::unrestricted(), [$groupId], ignoreHandledProblems: true)[0];

        self::assertEquals(new HostCounts(critical: 0, warning: 0, unknown: 0, pending: 0, okCount: 1), $group->hostCounts);
        self::assertSame([['down-acknowledged', HostColorEnum::Ok, false, 0]], $this->colors($group));
        self::assertSame(
            [['down-acknowledged', HostColorEnum::Critical, true, 0]],
            $this->colors($this->find(TestActingUsers::unrestricted(), [$groupId])[0]),
        );
    }

    public function testTheCountsCoverTheHostsBeyondTheLimit(): void
    {
        $hostIds = [];
        foreach (['a', 'b', 'c', 'd'] as $name) {
            $hostIds[] = $this->insertHost("down-{$name}", $this->pollerId, status: 1);
        }
        $hostIds[] = $this->insertHost('up', $this->pollerId);
        $groupId = $this->insertHostGroup('Linux', ...$hostIds);

        $limited = $this->find(TestActingUsers::unrestricted(), [$groupId], hostLimit: 2);

        self::assertSame(['down-a', 'down-b'], $this->hostNames($limited[0]));
        self::assertSame(5, $limited[0]->totalHosts());
        self::assertEquals(new HostCounts(critical: 4, warning: 0, unknown: 0, pending: 0, okCount: 1), $limited[0]->hostCounts);
    }

    public function testTheHostLimitAppliesToEachGroupOfTheRequest(): void
    {
        $sharedId = $this->insertHost('shared-warning', $this->pollerId);
        $this->insertService($sharedId, 'Cpu', status: 1);
        $linuxOwnId = $this->insertHost('linux-down', $this->pollerId, status: 1);
        $webOwnId = $this->insertHost('web-ok', $this->pollerId);
        $linuxId = $this->insertHostGroup('Linux', $sharedId, $linuxOwnId);
        $webId = $this->insertHostGroup('Web', $sharedId, $webOwnId);

        $groups = $this->find(TestActingUsers::unrestricted(), [$linuxId, $webId], hostLimit: 1);

        self::assertSame(['Linux', 'Web'], $this->names($groups));
        self::assertSame(['linux-down'], $this->hostNames($groups[0]));
        self::assertSame(['shared-warning'], $this->hostNames($groups[1]));
        self::assertSame([2, 2], [$groups[0]->totalHosts(), $groups[1]->totalHosts()]);
    }

    public function testADowntimeAloneMakesAProblemHandledWhenHandledProblemsAreIgnored(): void
    {
        $downInDowntimeId = $this->insertHost('down-in-downtime', $this->pollerId, status: 1, inDowntime: true);
        $criticalInDowntimeId = $this->insertHost('critical-in-downtime', $this->pollerId);
        $this->insertService($criticalInDowntimeId, 'Ping');
        $this->insertService($criticalInDowntimeId, 'Disk', status: 2, inDowntime: true);
        $groupId = $this->insertHostGroup('Linux', $downInDowntimeId, $criticalInDowntimeId);

        $group = $this->find(TestActingUsers::unrestricted(), [$groupId], ignoreHandledProblems: true)[0];

        self::assertEquals(new HostCounts(critical: 0, warning: 0, unknown: 0, pending: 0, okCount: 2), $group->hostCounts);
        self::assertSame(
            [['critical-in-downtime', HostColorEnum::Ok, false, 0], ['down-in-downtime', HostColorEnum::Ok, false, 0]],
            $this->colors($group),
        );
    }

    public function testARestrictedActorReadsOnlyTheHostGroupsItsAclResourcesGrant(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $grantedId = $this->insertHostGroup('Granted', $webId);
        $notGrantedId = $this->insertHostGroup('Not granted', $webId);
        $emptyNotGrantedId = $this->insertHostGroup('Empty not granted');
        $this->resourceAccess->hostGroupScope = AccessScope::restrictedTo(HostGroupId::class, [new HostGroupId($grantedId)]);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);

        // the host of the group not granted is visible: the group stays hidden all the same
        self::assertSame(
            ['Granted'],
            $this->names($this->find(TestActingUsers::restricted(7), [$grantedId, $notGrantedId, $emptyNotGrantedId])),
        );
        self::assertSame([], $this->find(TestActingUsers::restricted(7), [$notGrantedId]));
    }

    public function testARestrictedActorGrantedAllHostGroupsReadsAnyOfThem(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $linuxId = $this->insertHostGroup('Linux', $webId);
        $emptyId = $this->insertHostGroup('Empty');
        // what an ACL resource with "all host groups" gives
        $this->resourceAccess->hostGroupScope = AccessScope::unrestricted(HostGroupId::class);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);

        $groups = $this->find(TestActingUsers::restricted(7), [$linuxId, $emptyId]);

        self::assertSame(['Empty', 'Linux'], $this->names($groups));
        self::assertSame(['web-01'], $this->hostNames($groups[1]));
    }

    public function testARestrictedActorNeitherListsNorCountsTheHostsItMayNotSee(): void
    {
        $visibleId = $this->insertHost('a-visible', $this->pollerId);
        $hiddenDownId = $this->insertHost('b-hidden', $this->pollerId, status: 1);
        $this->insertService($hiddenDownId, 'Disk', status: 2);
        $groupId = $this->insertHostGroup('Linux', $visibleId, $hiddenDownId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $visibleId);
        // a grant to another Access Group does not count
        $this->grantInAclCache(self::ACCESS_GROUP_ID + 1, $hiddenDownId);

        $groups = $this->find(TestActingUsers::restricted(7), [$groupId]);

        self::assertSame(['a-visible'], $this->hostNames($groups[0]));
        self::assertEquals(new HostCounts(critical: 0, warning: 0, unknown: 0, pending: 0, okCount: 1), $groups[0]->hostCounts);
    }

    public function testARestrictedActorNeitherCountsNorListsTheServicesItMayNotSee(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $pingId = $this->insertService($webId, 'Ping', status: 0);
        $cpuId = $this->insertService($webId, 'Cpu', status: 1);
        $this->insertService($webId, 'Hidden disk', status: 2);
        $otherGroupDiskId = $this->insertService($webId, 'Other group disk', status: 2);
        $this->insertService($webId, 'Hidden memory', status: 1, acknowledged: true);
        $groupId = $this->insertHostGroup('Linux', $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId, $pingId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId, $cpuId);
        // granted to another Access Group only
        $this->grantInAclCache(self::ACCESS_GROUP_ID + 1, $webId, $otherGroupDiskId);

        $group = $this->find(TestActingUsers::restricted(7), [$groupId])[0];
        $host = $this->hosts($group)[0];

        self::assertEquals(
            new ServiceCounts(
                okCount: 1,
                pending: 0,
                warning: new ProblemCount(unhandled: 1, handled: 0),
                critical: ProblemCount::none(),
                unknown: ProblemCount::none(),
            ),
            $host->services,
        );
        self::assertEquals([new ServiceProblem('Cpu', ServiceProblemStatusEnum::Warning, false, false)], $host->problems->toArray());
        // the hidden critical services do not make the host critical
        self::assertEquals(new HostCounts(critical: 0, warning: 1, unknown: 0, pending: 0, okCount: 0), $group->hostCounts);
    }

    public function testAHostSharedByTwoGroupsCountsItsVisibleServicesInEach(): void
    {
        $sharedId = $this->insertHost('shared', $this->pollerId);
        $pingId = $this->insertService($sharedId, 'Ping');
        $cpuId = $this->insertService($sharedId, 'Cpu', status: 1);
        $this->insertService($sharedId, 'Hidden disk', status: 2);
        $linuxId = $this->insertHostGroup('Linux', $sharedId);
        $webId = $this->insertHostGroup('Web', $sharedId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $sharedId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $sharedId, $pingId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $sharedId, $cpuId);

        $groups = $this->find(TestActingUsers::restricted(7), [$linuxId, $webId]);

        $expected = new ServiceCounts(
            okCount: 1,
            pending: 0,
            warning: new ProblemCount(unhandled: 1, handled: 0),
            critical: ProblemCount::none(),
            unknown: ProblemCount::none(),
        );
        self::assertSame(['Linux', 'Web'], $this->names($groups));
        self::assertEquals($expected, $this->hosts($groups[0])[0]->services);
        self::assertEquals($expected, $this->hosts($groups[1])[0]->services);
        self::assertSame([['shared', HostColorEnum::Warning, false, 1]], $this->colors($groups[1]));
    }

    public function testTheHiddenServicesNeverTakeThePlaceOfAVisibleOneInTheList(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
            $this->insertService($webId, "Hidden critical {$name}", status: 2);
        }
        $warningId = $this->insertService($webId, 'Visible warning', status: 1);
        $groupId = $this->insertHostGroup('Linux', $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId, $warningId);

        $host = $this->hosts($this->find(TestActingUsers::restricted(7), [$groupId])[0])[0];

        self::assertEquals([new ServiceProblem('Visible warning', ServiceProblemStatusEnum::Warning, false, false)], $host->problems->toArray());
    }

    public function testARestrictedActorWhoseHiddenHostsAreTheMostSevereStillGetsItsVisibleHostsUpToTheLimit(): void
    {
        $hiddenId = $this->insertHost('a-hidden', $this->pollerId, status: 1);
        $visibleId = $this->insertHost('b-visible', $this->pollerId);
        $groupId = $this->insertHostGroup('Linux', $hiddenId, $visibleId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $visibleId);

        $groups = $this->find(TestActingUsers::restricted(7), [$groupId], hostLimit: 1);

        self::assertSame(['b-visible'], $this->hostNames($groups[0]));
        self::assertSame(1, $groups[0]->totalHosts());
    }

    public function testARestrictedActorWithoutAccessGroupReadsNothing(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $groupId = $this->insertHostGroup('Linux', $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);
        $this->resourceAccess->activeAccessGroupIds = new Collection([], AccessGroupId::class);

        self::assertSame([], $this->find(TestActingUsers::restricted(7), [$groupId]));
    }

    public function testARestrictedActorGrantedNoHostGroupReadsNothing(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $groupId = $this->insertHostGroup('Linux', $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);
        $this->resourceAccess->hostGroupScope = AccessScope::restrictedTo(HostGroupId::class, []);

        self::assertSame([], $this->find(TestActingUsers::restricted(7), [$groupId]));
    }

    public function testAHandledCriticalLeavesTheColourToAnUnhandledWarningWhenHandledProblemsAreIgnored(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $this->insertService($webId, 'Disk', status: 2, acknowledged: true);
        $this->insertService($webId, 'Cpu', status: 1);
        $groupId = $this->insertHostGroup('Linux', $webId);

        self::assertSame(
            [['web-01', HostColorEnum::Warning, false, 1]],
            $this->colors($this->find(TestActingUsers::unrestricted(), [$groupId], ignoreHandledProblems: true)[0]),
        );
        self::assertSame(
            [['web-01', HostColorEnum::Critical, false, 2]],
            $this->colors($this->find(TestActingUsers::unrestricted(), [$groupId])[0]),
        );
    }

    public function testAHandledHostDownTakesTheColourOfItsUnhandledServicesWhenHandledProblemsAreIgnored(): void
    {
        $acknowledgedId = $this->insertHost('a-down-acknowledged', $this->pollerId, status: 1, acknowledged: true);
        $this->insertService($acknowledgedId, 'Disk', status: 2);
        $inDowntimeId = $this->insertHost('b-unreachable-in-downtime', $this->pollerId, status: 2, inDowntime: true);
        $this->insertService($inDowntimeId, 'Disk', status: 2);
        $warningOnlyId = $this->insertHost('c-down-acknowledged-warning', $this->pollerId, status: 1, acknowledged: true);
        $this->insertService($warningOnlyId, 'Cpu', status: 1);
        $groupId = $this->insertHostGroup('Linux', $acknowledgedId, $inDowntimeId, $warningOnlyId);

        $group = $this->find(TestActingUsers::unrestricted(), [$groupId], ignoreHandledProblems: true)[0];

        self::assertSame(
            [
                ['a-down-acknowledged', HostColorEnum::Critical, false, 1],
                ['b-unreachable-in-downtime', HostColorEnum::Critical, false, 1],
                ['c-down-acknowledged-warning', HostColorEnum::Warning, false, 1],
            ],
            $this->colors($group),
        );
    }

    public function testAWarningRanksAboveAnUnknownOnTheSameHost(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $this->insertService($webId, 'Ntp', status: 3);
        $this->insertService($webId, 'Cpu', status: 1);
        $groupId = $this->insertHostGroup('Linux', $webId);

        $group = $this->find(TestActingUsers::unrestricted(), [$groupId])[0];

        self::assertSame([['web-01', HostColorEnum::Warning, false, 2]], $this->colors($group));
        self::assertSame(['Cpu', 'Ntp'], array_map(static fn (ServiceProblem $problem): string => $problem->name, $this->hosts($group)[0]->problems->toArray()));
    }

    public function testAPendingHostIsPendingUnlessAServiceIsInProblem(): void
    {
        $pendingId = $this->insertHost('a-pending', $this->pollerId, status: 4);
        $this->insertService($pendingId, 'Ping', status: 4);
        $pendingCriticalId = $this->insertHost('b-pending-critical', $this->pollerId, status: 4);
        $this->insertService($pendingCriticalId, 'Disk', status: 2);
        $groupId = $this->insertHostGroup('Linux', $pendingId, $pendingCriticalId);

        $group = $this->find(TestActingUsers::unrestricted(), [$groupId])[0];

        self::assertSame(
            [['b-pending-critical', HostColorEnum::Critical, false, 1], ['a-pending', HostColorEnum::Pending, false, 0]],
            $this->colors($group),
        );
        self::assertSame([HostStatusEnum::Pending, HostStatusEnum::Pending], array_map(static fn (HostHealth $host): HostStatusEnum => $host->status, $this->hosts($group)));
    }

    public function testARestrictedActorCountsAHostBeyondTheLimitWithItsVisibleServicesOnly(): void
    {
        $downId = $this->insertHost('a-down', $this->pollerId, status: 1);
        $okId = $this->insertHost('b-ok', $this->pollerId);
        $hiddenCriticalId = $this->insertHost('c-hidden-critical', $this->pollerId);
        $this->insertService($hiddenCriticalId, 'Disk', status: 2);
        $groupId = $this->insertHostGroup('Linux', $downId, $okId, $hiddenCriticalId);
        foreach ([$downId, $okId, $hiddenCriticalId] as $hostId) {
            $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId);
        }

        $group = $this->find(TestActingUsers::restricted(7), [$groupId], hostLimit: 1)[0];

        self::assertSame(['a-down'], $this->hostNames($group));
        // c-hidden-critical's only service is hidden: it counts as ok
        self::assertEquals(new HostCounts(critical: 1, warning: 0, unknown: 0, pending: 0, okCount: 2), $group->hostCounts);
    }

    public function testTheCountsBeyondTheLimitLeaveOutHandledProblemsWhenAsked(): void
    {
        $downId = $this->insertHost('a-down', $this->pollerId, status: 1);
        $downAcknowledgedId = $this->insertHost('b-down-acknowledged', $this->pollerId, status: 1, acknowledged: true);
        $warningId = $this->insertHost('c-warning', $this->pollerId);
        $this->insertService($warningId, 'Cpu', status: 1);
        $warningInDowntimeId = $this->insertHost('d-warning-in-downtime', $this->pollerId);
        $this->insertService($warningInDowntimeId, 'Cpu', status: 1, inDowntime: true);
        $okId = $this->insertHost('e-ok', $this->pollerId);
        $groupId = $this->insertHostGroup('Linux', $downId, $downAcknowledgedId, $warningId, $warningInDowntimeId, $okId);

        $group = $this->find(TestActingUsers::unrestricted(), [$groupId], hostLimit: 1, ignoreHandledProblems: true)[0];

        self::assertSame(['a-down'], $this->hostNames($group));
        self::assertEquals(new HostCounts(critical: 1, warning: 1, unknown: 0, pending: 0, okCount: 3), $group->hostCounts);
    }

    public function testARestrictedHostWhoseServicesAreAllHiddenIsListedOkWithoutService(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $this->insertService($webId, 'Disk', status: 2);
        $this->insertService($webId, 'Cpu', status: 1);
        $groupId = $this->insertHostGroup('Linux', $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);

        $group = $this->find(TestActingUsers::restricted(7), [$groupId])[0];

        self::assertSame([['web-01', HostColorEnum::Ok, false, 0]], $this->colors($group));
        self::assertEquals(ServiceCounts::none(), $this->hosts($group)[0]->services);
        self::assertCount(0, $this->hosts($group)[0]->problems);
    }

    /**
     * Matches Resources Status' buildAclExistsCondition: any ACL cache row of the host, a service row included.
     */
    public function testAHostGrantedThroughOneOfItsServicesOnlyIsVisible(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $cpuId = $this->insertService($webId, 'Cpu', status: 1);
        $this->insertService($webId, 'Disk', status: 2);
        $groupId = $this->insertHostGroup('Linux', $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId, $cpuId);

        $group = $this->find(TestActingUsers::restricted(7), [$groupId])[0];

        self::assertSame([['web-01', HostColorEnum::Warning, false, 1]], $this->colors($group));
    }

    public function testItListsAtMostFiveServicesInProblemForEachHost(): void
    {
        $hostIds = [];
        foreach (['web-01', 'web-02'] as $hostName) {
            $hostIds[] = $hostId = $this->insertHost($hostName, $this->pollerId);
            foreach (['a', 'b', 'c', 'd', 'e', 'f'] as $name) {
                $this->insertService($hostId, "Critical {$name}", status: 2);
            }
        }
        $groupId = $this->insertHostGroup('Linux', ...$hostIds);

        $hosts = $this->hosts($this->find(TestActingUsers::unrestricted(), [$groupId])[0]);

        self::assertSame([5, 5], array_map(static fn (HostHealth $host): int => count($host->problems), $hosts));
        self::assertSame([6, 6], array_map(static fn (HostHealth $host): int => $host->services->critical->unhandled, $hosts));
    }

    public function testAHostOnAStoppedOrSilentPollerKeepsItsColourAndIsCountedApart(): void
    {
        $runningId = $this->insertHost('a-running', $this->pollerId, status: 1);
        $stoppedId = $this->insertHost('b-stopped', $this->insertPoller(running: false), status: 1);
        $silentId = $this->insertHost('c-silent', $this->insertPoller(silentForSeconds: 660));
        $this->insertService($silentId, 'Cpu', status: 1);
        $recentId = $this->insertHost('d-recent', $this->insertPoller(silentForSeconds: 60));
        $groupId = $this->insertHostGroup('Linux', $runningId, $stoppedId, $silentId, $recentId);

        $group = $this->find(TestActingUsers::unrestricted(), [$groupId], hostLimit: 1)[0];

        self::assertSame(2, $group->hostsOnStoppedPoller);
        self::assertEquals(new HostCounts(critical: 2, warning: 1, unknown: 0, pending: 0, okCount: 1), $group->hostCounts);

        $all = $this->hosts($this->find(TestActingUsers::unrestricted(), [$groupId])[0]);
        self::assertSame(
            [['a-running', HostColorEnum::Critical, true], ['b-stopped', HostColorEnum::Critical, false], ['c-silent', HostColorEnum::Warning, false], ['d-recent', HostColorEnum::Ok, true]],
            array_map(static fn (HostHealth $host): array => [$host->name, $host->color, $host->isPollerRunning], $all),
        );
    }

    /**
     * The header's poller indicator says stopped from the timeout on: the boundary is the same here.
     */
    public function testAPollerIsAliveForLessThanTheTimeoutSinceItWasLastHeardFrom(): void
    {
        $justAliveId = $this->insertHost('a-just-alive', $this->insertPoller(silentForSeconds: HostHealth::POLLER_ALIVE_TIMEOUT - 1));
        $timedOutId = $this->insertHost('b-timed-out', $this->insertPoller(silentForSeconds: HostHealth::POLLER_ALIVE_TIMEOUT));
        $neverHeardId = $this->insertHost('c-never-heard', $this->insertPoller(silentForSeconds: null));
        $groupId = $this->insertHostGroup('Linux', $justAliveId, $timedOutId, $neverHeardId);

        $group = $this->find(TestActingUsers::unrestricted(), [$groupId])[0];

        self::assertSame(
            [['a-just-alive', true], ['b-timed-out', false], ['c-never-heard', false]],
            array_map(static fn (HostHealth $host): array => [$host->name, $host->isPollerRunning], $this->hosts($group)),
        );
        self::assertSame(2, $group->hostsOnStoppedPoller);
    }

    public function testAHostOnADeletedPollerIsOnAStoppedPollerEvenIfItRuns(): void
    {
        $deletedId = $this->insertHost('a-deleted-poller', $this->insertPoller(deleted: true));
        $runningId = $this->insertHost('b-running', $this->pollerId);
        $groupId = $this->insertHostGroup('Linux', $deletedId, $runningId);

        $group = $this->find(TestActingUsers::unrestricted(), [$groupId])[0];

        self::assertSame(1, $group->hostsOnStoppedPoller);
        self::assertSame(
            [['a-deleted-poller', false], ['b-running', true]],
            array_map(static fn (HostHealth $host): array => [$host->name, $host->isPollerRunning], $this->hosts($group)),
        );
    }

    /**
     * Matches Resources Status, which joins `instances` the same way.
     */
    public function testAHostWhosePollerHasNoInstanceRowIsLeftOut(): void
    {
        $knownId = $this->insertHost('a-known-poller', $this->pollerId);
        $orphanId = $this->insertHost('b-unknown-poller', random_int(100_000_000, 2_000_000_000), status: 1);
        $groupId = $this->insertHostGroup('Linux', $knownId, $orphanId);

        $group = $this->find(TestActingUsers::unrestricted(), [$groupId])[0];

        self::assertSame(['a-known-poller'], $this->hostNames($group));
        self::assertSame(1, $group->totalHosts());
        self::assertSame(0, $group->hostsOnStoppedPoller);
    }

    public function testARestrictedActorDoesNotCountTheHiddenHostsOnAStoppedPoller(): void
    {
        $visibleId = $this->insertHost('a-visible', $this->pollerId);
        $hiddenId = $this->insertHost('b-hidden-stopped', $this->insertPoller(running: false));
        $groupId = $this->insertHostGroup('Linux', $visibleId, $hiddenId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $visibleId);

        $restricted = $this->find(TestActingUsers::restricted(7), [$groupId])[0];

        self::assertSame(['a-visible'], $this->hostNames($restricted));
        self::assertSame(0, $restricted->hostsOnStoppedPoller);
        self::assertSame(1, $this->find(TestActingUsers::unrestricted(), [$groupId])[0]->hostsOnStoppedPoller);
    }

    /**
     * A host of each colour, two critical ones (unreachable, and with an acknowledged critical service), named in
     * alphabetical order from the healthiest when handled problems count.
     */
    private function insertRankingFixtures(): int
    {
        $okId = $this->insertHost('a-ok', $this->pollerId);
        $this->insertService($okId, 'Ping');
        $pendingId = $this->insertHost('b-pending', $this->pollerId, status: null);
        $unknownId = $this->insertHost('c-unknown', $this->pollerId);
        $this->insertService($unknownId, 'Ntp', status: 3);
        $warningId = $this->insertHost('d-warning', $this->pollerId);
        $this->insertService($warningId, 'Cpu', status: 1);
        $handledCriticalId = $this->insertHost('e-critical-handled', $this->pollerId);
        $this->insertService($handledCriticalId, 'Disk', status: 2, acknowledged: true);
        $unreachableId = $this->insertHost('f-unreachable', $this->pollerId, status: 2);

        return $this->insertHostGroup('Linux', $okId, $pendingId, $unknownId, $warningId, $handledCriticalId, $unreachableId);
    }

    /**
     * @param list<int> $hostGroupIds
     *
     * @return list<HostGroupHealth>
     */
    private function find(ActingUser $actor, array $hostGroupIds, ?int $hostLimit = null, bool $ignoreHandledProblems = false): array
    {
        $criteria = HostGroupHealthCriteria::forActor($actor)
            ->withHostGroupIds($hostGroupIds)
            ->withIgnoreHandledProblems($ignoreHandledProblems);
        if ($hostLimit !== null) {
            $criteria = $criteria->withHostLimit($hostLimit);
        }

        return array_values($this->repository->find($criteria)->toArray());
    }

    /**
     * @param list<HostGroupHealth> $groups
     *
     * @return list<string>
     */
    private function names(array $groups): array
    {
        return array_map(static fn (HostGroupHealth $group): string => $group->name, $groups);
    }

    /**
     * @return list<HostHealth>
     */
    private function hosts(HostGroupHealth $group): array
    {
        return array_values($group->hosts->toArray());
    }

    /**
     * The name, colour, whether down, and services in the colour of each host, in their order.
     *
     * @return list<array{string, HostColorEnum, bool, int}>
     */
    private function colors(HostGroupHealth $group): array
    {
        return array_map(
            static fn (HostHealth $host): array => [$host->name, $host->color, $host->isHostDown, $host->affectedServices],
            $this->hosts($group),
        );
    }

    /**
     * The time of the fixed clock: the pollers' last_alive is written against it.
     */
    private function realTimeNow(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    /**
     * @return list<string>
     */
    private function hostNames(HostGroupHealth $group): array
    {
        return array_map(static fn (HostHealth $host): string => $host->name, $this->hosts($group));
    }
}
