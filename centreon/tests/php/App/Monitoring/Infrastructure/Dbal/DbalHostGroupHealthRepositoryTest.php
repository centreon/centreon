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
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeResources;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Tests\App\Shared\Infrastructure\Legacy\Double\RecordingLogger;

final class DbalHostGroupHealthRepositoryTest extends KernelTestCase
{
    use InsertsRealTimeResources;
    private const ACCESS_GROUP_ID = 1_000_001;
    private const HOST_CATEGORY_TAG = 3;

    private DbalHostGroupHealthRepository $repository;

    private FakeResourceAccessRepository $resourceAccess;

    private RecordingLogger $logger;

    private int $pollerId;

    protected function setUp(): void
    {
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
            $this->logger = new RecordingLogger(),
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
        $dbId = $this->insertHost('db-01', $this->pollerId, status: 1, acknowledged: true, inDowntime: true);
        $linuxId = $this->insertHostGroup('Linux', $webId, $dbId);
        $unrequestedId = $this->insertHostGroup('Unrequested', $webId);

        $groups = $this->find(TestActingUsers::unrestricted(), [$linuxId, 999_999_999]);

        self::assertSame(['Linux'], $this->names($groups));
        self::assertNotContains($unrequestedId, array_map(static fn (HostGroupHealth $group): int => $group->hostGroupId->value, $groups));

        $linux = $groups[0];
        self::assertSame($linuxId, $linux->hostGroupId->value);
        self::assertEquals(new HostCounts(critical: 2, warning: 0, unknown: 0, pending: 0, okCount: 0), $linux->hostCounts);
        // a host down comes first, whatever its services
        self::assertSame(['db-01', 'web-01'], $this->hostNames($linux));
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

    public function testItLogsWhoReadWhichHostGroupsByIdOnly(): void
    {
        $grantedId = $this->insertHostGroup('secret-granted');
        $notGrantedId = $this->insertHostGroup('secret-not-granted');
        $this->resourceAccess->hostGroupScope = AccessScope::restrictedTo(HostGroupId::class, [new HostGroupId($grantedId)]);

        $this->find(TestActingUsers::restricted(7), [$grantedId, $notGrantedId]);

        self::assertSame(
            [
                'level' => 'debug',
                'message' => 'Host group health: read the host groups the actor may see among the requested ones',
                'context' => ['user_id' => 7, 'requested_host_group_ids' => [$grantedId, $notGrantedId], 'returned_host_group_ids' => [$grantedId]],
            ],
            $this->logger->lastRecord(),
        );
        self::assertStringNotContainsString('secret', json_encode($this->logger->records(), flags: JSON_THROW_ON_ERROR));
    }

    public function testItLogsApartThatTheScopeAllowsNothing(): void
    {
        $groupId = $this->insertHostGroup('Linux');
        $this->resourceAccess->hostGroupScope = AccessScope::restrictedTo(HostGroupId::class, []);

        $this->find(TestActingUsers::restricted(7), [$groupId]);

        self::assertSame(
            [
                'level' => 'debug',
                'message' => 'Host group health: the actor may see no host group or no host, nothing is read',
                'context' => ['user_id' => 7, 'requested_host_group_ids' => [$groupId]],
            ],
            $this->logger->lastRecord(),
        );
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
     * @return list<string>
     */
    private function hostNames(HostGroupHealth $group): array
    {
        return array_map(static fn (HostHealth $host): string => $host->name, $this->hosts($group));
    }
}
