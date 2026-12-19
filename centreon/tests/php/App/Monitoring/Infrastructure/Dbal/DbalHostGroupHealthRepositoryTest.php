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

use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostStatusEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\ProblemCount;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceStatusEnum;
use App\Monitoring\Domain\Repository\Criteria\HostGroupHealthCriteria;
use App\Monitoring\Infrastructure\Dbal\DbalHostGroupHealthRepository;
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

final class DbalHostGroupHealthRepositoryTest extends KernelTestCase
{
    use InsertsRealTimeResources;
    private const ACCESS_GROUP_ID = 1_000_001;

    private DbalHostGroupHealthRepository $repository;

    private FakeResourceAccessRepository $resourceAccess;

    private int $pollerId;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $connection;

        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(self::ACCESS_GROUP_ID)], AccessGroupId::class);

        $this->repository = new DbalHostGroupHealthRepository(
            $connection,
            new AccessScopeResolver($this->resourceAccess),
            new HostHealthTransformer(),
            new ServiceProblemTransformer(),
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
        $emptyId = $this->insertHostGroup('Empty');
        $unrequestedId = $this->insertHostGroup('Unrequested', $webId);

        $groups = $this->find(TestActingUsers::unrestricted(), [$linuxId, $emptyId, 999_999_999]);

        self::assertSame(['Empty', 'Linux'], $this->names($groups));
        self::assertNotContains($unrequestedId, array_map(static fn (HostGroupHealth $group): int => $group->hostGroupId->value, $groups));
        self::assertSame(0, $groups[0]->totalHosts);
        self::assertSame([], $groups[0]->hosts);

        $linux = $groups[1];
        self::assertSame($linuxId, $linux->hostGroupId->value);
        self::assertSame(2, $linux->totalHosts);
        // a host down comes first, whatever its services
        self::assertSame(['db-01', 'web-01'], $this->hostNames($linux));
        self::assertEquals(
            new HostHealth(
                hostId: $linux->hosts[0]->hostId,
                name: 'db-01',
                status: HostStatusEnum::Down,
                isAcknowledged: true,
                isInDowntime: true,
                services: ServiceCounts::none(),
                problems: [],
            ),
            $linux->hosts[0],
        );
        self::assertSame($webId, $linux->hosts[1]->hostId->value);
        self::assertEquals(
            new ServiceCounts(
                okCount: 2,
                pending: 2,
                warning: new ProblemCount(unhandled: 1, handled: 1),
                critical: new ProblemCount(unhandled: 1, handled: 1),
                unknown: new ProblemCount(unhandled: 0, handled: 1),
            ),
            $linux->hosts[1]->services,
        );
        // the most severe first, an unhandled problem before a handled one of the same status, at most five
        self::assertEquals(
            [
                new ServiceProblem('Disk', ServiceStatusEnum::Critical, false, false),
                new ServiceProblem('Http', ServiceStatusEnum::Critical, false, true),
                new ServiceProblem('Cpu', ServiceStatusEnum::Warning, false, false),
                new ServiceProblem('Memory', ServiceStatusEnum::Warning, true, false),
                new ServiceProblem('Ntp', ServiceStatusEnum::Unknown, true, false),
            ],
            $linux->hosts[1]->problems,
        );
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
        self::assertSame(1, $groups[0]->totalHosts);
        self::assertSame(['web-01'], $this->hostNames($groups[1]));
    }

    public function testItRanksHostsTheMostSevereFirstAndCountsThoseBeyondTheLimit(): void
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
        $groupId = $this->insertHostGroup('Linux', $okId, $pendingId, $unknownId, $warningId, $handledCriticalId, $unreachableId);

        $all = $this->find(TestActingUsers::unrestricted(), [$groupId]);
        self::assertSame(
            ['f-unreachable', 'e-critical-handled', 'd-warning', 'c-unknown', 'b-pending', 'a-ok'],
            $this->hostNames($all[0]),
        );
        self::assertSame(HostStatusEnum::Pending, $all[0]->hosts[4]->status);

        $limited = $this->find(TestActingUsers::unrestricted(), [$groupId], hostLimit: 2);
        self::assertSame(['f-unreachable', 'e-critical-handled'], $this->hostNames($limited[0]));
        self::assertSame(6, $limited[0]->totalHosts);
    }

    public function testARestrictedActorReadsOnlyTheHostGroupsItsAclResourcesGrant(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $grantedId = $this->insertHostGroup('Granted', $webId);
        $notGrantedId = $this->insertHostGroup('Not granted', $webId);
        $this->resourceAccess->hostGroupScope = AccessScope::restrictedTo(HostGroupId::class, [new HostGroupId($grantedId)]);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);

        // the host of the group not granted is visible: the group stays hidden all the same
        self::assertSame(['Granted'], $this->names($this->find(TestActingUsers::restricted(7), [$grantedId, $notGrantedId])));
        self::assertSame([], $this->find(TestActingUsers::restricted(7), [$notGrantedId]));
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
        self::assertSame(1, $groups[0]->totalHosts);
    }

    public function testARestrictedActorNeitherCountsNorListsTheServicesItMayNotSee(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $pingId = $this->insertService($webId, 'Ping', status: 0);
        $cpuId = $this->insertService($webId, 'Cpu', status: 1);
        $this->insertService($webId, 'Hidden disk', status: 2);
        $this->insertService($webId, 'Hidden memory', status: 1, acknowledged: true);
        $groupId = $this->insertHostGroup('Linux', $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId, $pingId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId, $cpuId);

        $host = $this->find(TestActingUsers::restricted(7), [$groupId])[0]->hosts[0];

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
        self::assertEquals([new ServiceProblem('Cpu', ServiceStatusEnum::Warning, false, false)], $host->problems);
    }

    public function testARestrictedActorWhoseHiddenHostsAreTheMostSevereStillGetsItsVisibleHostsUpToTheLimit(): void
    {
        $hiddenId = $this->insertHost('a-hidden', $this->pollerId, status: 1);
        $visibleId = $this->insertHost('b-visible', $this->pollerId);
        $groupId = $this->insertHostGroup('Linux', $hiddenId, $visibleId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $visibleId);

        $groups = $this->find(TestActingUsers::restricted(7), [$groupId], hostLimit: 1);

        self::assertSame(['b-visible'], $this->hostNames($groups[0]));
        self::assertSame(1, $groups[0]->totalHosts);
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

    /**
     * @param list<int> $hostGroupIds
     *
     * @return list<HostGroupHealth>
     */
    private function find(ActingUser $actor, array $hostGroupIds, ?int $hostLimit = null): array
    {
        $criteria = HostGroupHealthCriteria::forActor($actor)->withHostGroupIds($hostGroupIds);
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
     * @return list<string>
     */
    private function hostNames(HostGroupHealth $group): array
    {
        return array_map(static fn (HostHealth $host): string => $host->name, $group->hosts);
    }
}
