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

use App\Monitoring\Domain\Model\Resource\MonitoredGroup;
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
use App\Monitoring\Infrastructure\Dbal\DbalMonitoredGroupRepository;
use App\Monitoring\Infrastructure\Dbal\MonitoredGroupTransformer;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeRows;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DbalMonitoredGroupRepositoryTest extends KernelTestCase
{
    use InsertsRealTimeRows;
    private const ACCESS_GROUP_ID = 1_000_001;

    private DbalMonitoredGroupRepository $repository;

    private FakeResourceAccessRepository $resourceAccess;

    private int $pollerId;

    /** every group, poller and host is named after it, and every listing filters on it */
    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $connection;

        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(self::ACCESS_GROUP_ID)], AccessGroupId::class);

        $this->repository = new DbalMonitoredGroupRepository($connection, new AccessScopeResolver($this->resourceAccess), new MonitoredGroupTransformer());

        $this->tag = 'grp' . bin2hex(random_bytes(4));
        $this->pollerId = $this->insertPoller();
        $this->realTimeConnection->update('instances', ['name' => "{$this->tag}-central"], ['instance_id' => $this->pollerId]);
    }

    public function testTheHostGroupsListedHoldAnEnabledRealHostByName(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $disabledId = $this->insertHost("{$this->tag}-disabled", $this->pollerId, enabled: false);
        $moduleId = $this->insertHost('_Module_Meta' . $this->tag, $this->pollerId);
        $linuxId = $this->insertHostGroup("{$this->tag}-linux", $webId);
        $allId = $this->insertHostGroup("{$this->tag}-all", $webId, $disabledId);
        $this->insertHostGroup("{$this->tag}-empty");
        $this->insertHostGroup("{$this->tag}-disabled", $disabledId);
        $this->insertHostGroup("{$this->tag}-module", $moduleId);

        self::assertEquals(
            [new MonitoredGroup($allId, "{$this->tag}-all"), new MonitoredGroup($linuxId, "{$this->tag}-linux")],
            $this->listed($this->repository->findHostGroups($this->criteria(TestActingUsers::unrestricted()))),
        );
    }

    public function testARestrictedActorListsTheHostGroupsItMaySeeHoldingAHostItMaySee(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $dbId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $visibleId = $this->insertHostGroup("{$this->tag}-a", $webId);
        $hiddenHostsId = $this->insertHostGroup("{$this->tag}-b", $dbId);
        $hiddenGroupId = $this->insertHostGroup("{$this->tag}-c", $webId);
        $this->resourceAccess->hostGroupScope = AccessScope::restrictedTo(HostGroupId::class, [new HostGroupId($visibleId), new HostGroupId($hiddenHostsId)]);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);
        // a service row grants the service, not its host
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $dbId, 1);

        self::assertSame([$visibleId], $this->ids($this->repository->findHostGroups($this->criteria(TestActingUsers::restricted(7)))));
        self::assertContains($hiddenGroupId, $this->ids($this->repository->findHostGroups($this->criteria(TestActingUsers::unrestricted()))));
    }

    public function testTheServiceGroupsListedHoldAnEnabledServiceOfAnEnabledHost(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $pingId = $this->insertService($webId, 'ping');
        $oldId = $this->insertService($webId, 'old', enabled: false);
        $disabledHostId = $this->insertHost("{$this->tag}-disabled", $this->pollerId, enabled: false);
        $serviceOfDisabledHostId = $this->insertService($disabledHostId, 'ping');
        $networkId = $this->insertServiceGroup("{$this->tag}-network", [$webId, $pingId], [$webId, $oldId]);
        $this->insertServiceGroup("{$this->tag}-old", [$webId, $oldId]);
        $this->insertServiceGroup("{$this->tag}-gone", [$disabledHostId, $serviceOfDisabledHostId]);
        $this->insertServiceGroup("{$this->tag}-empty");

        self::assertEquals(
            [new MonitoredGroup($networkId, "{$this->tag}-network")],
            $this->listed($this->repository->findServiceGroups($this->criteria(TestActingUsers::unrestricted()))),
        );
    }

    public function testARestrictedActorListsTheServiceGroupsItMaySeeHoldingAServiceItMaySee(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $pingId = $this->insertService($webId, 'ping');
        $diskId = $this->insertService($webId, 'disk');
        $visibleId = $this->insertServiceGroup("{$this->tag}-a", [$webId, $pingId]);
        $this->insertServiceGroup("{$this->tag}-b", [$webId, $diskId]);
        $this->insertServiceGroup("{$this->tag}-c", [$webId, $pingId]);
        $this->resourceAccess->serviceGroupScope = AccessScope::restrictedTo(ServiceGroupId::class, [new ServiceGroupId($visibleId)]);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId, $pingId);
        // a host row grants the host, not its services
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);

        self::assertSame([$visibleId], $this->ids($this->repository->findServiceGroups($this->criteria(TestActingUsers::restricted(7)))));
    }

    public function testAHostGroupWhoseHostsAreAllOnADeletedPollerIsNotListed(): void
    {
        $deletedPollerId = $this->insertDeletedPoller();
        $goneId = $this->insertHost("{$this->tag}-gone", $deletedPollerId);
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $mixedId = $this->insertHostGroup("{$this->tag}-mixed", $goneId, $webId);
        $this->insertHostGroup("{$this->tag}-gone", $goneId);

        self::assertSame([$mixedId], $this->ids($this->repository->findHostGroups($this->criteria(TestActingUsers::unrestricted()))));
    }

    public function testAServiceGroupWhoseServicesAreAllOnADeletedPollerIsNotListed(): void
    {
        $deletedPollerId = $this->insertDeletedPoller();
        $goneId = $this->insertHost("{$this->tag}-gone", $deletedPollerId);
        $gonePingId = $this->insertService($goneId, 'ping');
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $pingId = $this->insertService($webId, 'ping');
        $mixedId = $this->insertServiceGroup("{$this->tag}-mixed", [$goneId, $gonePingId], [$webId, $pingId]);
        $this->insertServiceGroup("{$this->tag}-gone", [$goneId, $gonePingId]);

        self::assertSame([$mixedId], $this->ids($this->repository->findServiceGroups($this->criteria(TestActingUsers::unrestricted()))));
    }

    public function testThePollersListedMonitorAnEnabledRealHostAndAreNotDeleted(): void
    {
        $this->insertHost("{$this->tag}-web", $this->pollerId);
        $emptyPollerId = $this->insertPoller();
        $this->realTimeConnection->update('instances', ['name' => "{$this->tag}-empty"], ['instance_id' => $emptyPollerId]);
        $this->insertHost("{$this->tag}-disabled", $emptyPollerId, enabled: false);
        $this->insertHost('_Module_Meta' . $this->tag, $emptyPollerId);
        $deletedPollerId = $this->insertPoller();
        $this->realTimeConnection->update('instances', ['name' => "{$this->tag}-deleted", 'deleted' => 1], ['instance_id' => $deletedPollerId]);
        $this->insertHost("{$this->tag}-gone", $deletedPollerId);

        self::assertEquals(
            [new MonitoredGroup($this->pollerId, "{$this->tag}-central")],
            $this->listed($this->repository->findPollers($this->criteria(TestActingUsers::unrestricted()))),
        );
    }

    public function testARestrictedActorListsThePollersItMaySeeMonitoringAHostItMaySee(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $otherPollerId = $this->insertPoller();
        $this->realTimeConnection->update('instances', ['name' => "{$this->tag}-remote"], ['instance_id' => $otherPollerId]);
        $remoteHostId = $this->insertHost("{$this->tag}-remote-web", $otherPollerId);
        $thirdPollerId = $this->insertPoller();
        $this->realTimeConnection->update('instances', ['name' => "{$this->tag}-third"], ['instance_id' => $thirdPollerId]);
        $this->insertHost("{$this->tag}-third-web", $thirdPollerId);
        $this->resourceAccess->pollerScope = AccessScope::restrictedTo(PollerId::class, [new PollerId($this->pollerId), new PollerId($thirdPollerId)]);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $remoteHostId);

        self::assertSame([$this->pollerId], $this->ids($this->repository->findPollers($this->criteria(TestActingUsers::restricted(7)))));
    }

    public function testAnActorWithoutAccessGroupListsNothing(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $this->insertHostGroup("{$this->tag}-linux", $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);
        $this->resourceAccess->activeAccessGroupIds = new Collection([], AccessGroupId::class);

        $page = $this->repository->findHostGroups($this->criteria(TestActingUsers::restricted(7))->withPagination(new Pagination(1, 10)));
        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(0, $page->getTotalItems());
        self::assertSame([], $this->ids($this->repository->findPollers($this->criteria(TestActingUsers::restricted(7)))));
    }

    public function testAnActorWhoseAclResourcesGrantNoGroupListsNoGroup(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $pingId = $this->insertService($webId, 'ping');
        $this->insertHostGroup("{$this->tag}-linux", $webId);
        $this->insertServiceGroup("{$this->tag}-network", [$webId, $pingId]);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId, $pingId);
        $this->resourceAccess->hostGroupScope = AccessScope::restrictedTo(HostGroupId::class, []);
        $this->resourceAccess->serviceGroupScope = AccessScope::restrictedTo(ServiceGroupId::class, []);

        self::assertSame([], $this->ids($this->repository->findHostGroups($this->criteria(TestActingUsers::restricted(7)))));
        self::assertSame([], $this->ids($this->repository->findServiceGroups($this->criteria(TestActingUsers::restricted(7)))));
    }

    public function testTheNameFilterTheSortAndThePaginationCombine(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $aId = $this->insertHostGroup("{$this->tag}-a", $webId);
        $bId = $this->insertHostGroup("{$this->tag}-b", $webId);
        $cId = $this->insertHostGroup("{$this->tag}-c_d", $webId);
        $this->insertHostGroup("{$this->tag}-cxd", $webId);

        $criteria = $this->criteria(TestActingUsers::unrestricted());
        self::assertSame([$aId, $bId], array_slice($this->ids($this->repository->findHostGroups($criteria)), 0, 2));
        // wildcards are taken literally
        self::assertSame([$cId], $this->ids($this->repository->findHostGroups(MonitoredResourceCriteria::forActor(TestActingUsers::unrestricted())->withName("{$this->tag}-c_"))));

        $page = $this->repository->findHostGroups($criteria->withSort('name', SortDirectionEnum::DESC)->withPagination(new Pagination(2, 2)));
        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(4, $page->getTotalItems());
        self::assertSame([$bId, $aId], $this->ids($page));
    }

    private function insertDeletedPoller(): int
    {
        $pollerId = $this->insertPoller();
        $this->realTimeConnection->update('instances', ['name' => "{$this->tag}-deleted", 'deleted' => 1], ['instance_id' => $pollerId]);

        return $pollerId;
    }

    private function criteria(ActingUser $actor): MonitoredResourceCriteria
    {
        return MonitoredResourceCriteria::forActor($actor)->withName($this->tag);
    }

    /**
     * @param iterable<MonitoredGroup> $groups
     *
     * @return list<MonitoredGroup>
     */
    private function listed(iterable $groups): array
    {
        $listed = [];
        foreach ($groups as $group) {
            $listed[] = $group;
        }

        return $listed;
    }

    /**
     * @param iterable<MonitoredGroup> $groups
     *
     * @return list<int>
     */
    private function ids(iterable $groups): array
    {
        return array_map(static fn (MonitoredGroup $group): int => $group->id, $this->listed($groups));
    }
}
