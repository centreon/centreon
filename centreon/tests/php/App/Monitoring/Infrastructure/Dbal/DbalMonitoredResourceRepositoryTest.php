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

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
use App\Monitoring\Infrastructure\Dbal\DbalMonitoredResourceRepository;
use App\Monitoring\Infrastructure\Dbal\MonitoredHostTransformer;
use App\Monitoring\Infrastructure\Dbal\MonitoredServiceTransformer;
use App\Security\Domain\Aggregate\AccessGroupId;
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

final class DbalMonitoredResourceRepositoryTest extends KernelTestCase
{
    use InsertsRealTimeRows;
    private const ACCESS_GROUP_ID = 1_000_001;
    private const OTHER_ACCESS_GROUP_ID = 1_000_002;

    private DbalMonitoredResourceRepository $repository;

    private FakeResourceAccessRepository $resourceAccess;

    private int $pollerId;

    /** every host is named after it, and every listing filters on it: rows other tests leave never show up */
    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $connection;

        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(self::ACCESS_GROUP_ID)], AccessGroupId::class);

        $this->repository = new DbalMonitoredResourceRepository(
            $connection,
            new AccessScopeResolver($this->resourceAccess),
            new MonitoredHostTransformer(),
            new MonitoredServiceTransformer(),
        );

        $this->pollerId = $this->insertPoller();
        $this->tag = 'res' . bin2hex(random_bytes(4));
    }

    public function testItFindsTheRequestedHostsAndServices(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $pingId = $this->insertService($hostId, 'ping', displayName: 'Ping');
        $diskId = $this->insertService($hostId, 'disk', displayName: '');

        $found = $this->repository->findAccessible(
            $this->ids(new MonitoredResourceId($hostId), new MonitoredResourceId($hostId, $pingId), new MonitoredResourceId($hostId, $diskId)),
            TestActingUsers::unrestricted(),
        );

        $expected = [
            new MonitoredResource(new MonitoredResourceId($hostId), "{$this->tag}-web", null, $this->pollerId),
            new MonitoredResource(new MonitoredResourceId($hostId, $pingId), "{$this->tag}-web", 'ping', $this->pollerId, 'Ping'),
            // an empty display name is no display name
            new MonitoredResource(new MonitoredResourceId($hostId, $diskId), "{$this->tag}-web", 'disk', $this->pollerId),
        ];
        self::assertEquals($this->indexed($expected), $this->indexed($found));
    }

    public function testWhatIsUnknownOrNoLongerMonitoredIsNotFound(): void
    {
        $disabledHostId = $this->insertHost("{$this->tag}-off", $this->pollerId, enabled: false);
        $serviceOfDisabledHostId = $this->insertService($disabledHostId, 'ping');
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $disabledServiceId = $this->insertService($hostId, 'disk', enabled: false);

        $found = $this->repository->findAccessible(
            $this->ids(
                new MonitoredResourceId($disabledHostId),
                new MonitoredResourceId($disabledHostId, $serviceOfDisabledHostId),
                new MonitoredResourceId($hostId, $disabledServiceId),
                new MonitoredResourceId($hostId, random_int(100_000_000, 2_000_000_000)),
                new MonitoredResourceId(random_int(100_000_000, 2_000_000_000)),
            ),
            TestActingUsers::unrestricted(),
        );

        self::assertCount(0, $found);
    }

    public function testWhatADeletedPollerHeldIsNeitherFoundNorListed(): void
    {
        $deletedPollerId = $this->insertPoller();
        // a deleted poller keeps its row, flagged deleted; a poller row removed takes its hosts along (foreign key)
        $this->realTimeConnection->update('instances', ['deleted' => 1], ['instance_id' => $deletedPollerId]);
        $onDeletedId = $this->insertHost("{$this->tag}-deleted", $deletedPollerId);
        $serviceOnDeletedId = $this->insertService($onDeletedId, 'ping', displayName: 'Ping');
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);

        $found = $this->repository->findAccessible(
            $this->ids(
                new MonitoredResourceId($onDeletedId),
                new MonitoredResourceId($onDeletedId, $serviceOnDeletedId),
                new MonitoredResourceId($hostId),
            ),
            TestActingUsers::unrestricted(),
        );

        self::assertSame(["{$hostId}:"], $this->keys($found));
        // the choices offered are the resources that can be commented
        self::assertSame(["{$hostId}:"], $this->keys($this->repository->findHosts($this->criteria(TestActingUsers::unrestricted()))));
        self::assertSame([], $this->keys($this->repository->findServices($this->criteria(TestActingUsers::unrestricted()))));
    }

    public function testAServiceIsFoundOnlyOnTheHostItWasAskedOn(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $dbId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $webPingId = $this->insertService($webId, 'ping');
        $dbDiskId = $this->insertService($dbId, 'disk');
        // the query reads every requested host with every requested service id: this pair was not asked
        $this->realTimeConnection->insert('services', ['host_id' => $webId, 'service_id' => $dbDiskId, 'description' => 'disk', 'enabled' => 1]);

        $found = $this->repository->findAccessible(
            $this->ids(new MonitoredResourceId($webId, $webPingId), new MonitoredResourceId($dbId, $dbDiskId)),
            TestActingUsers::unrestricted(),
        );

        self::assertEqualsCanonicalizing(["{$webId}:{$webPingId}", "{$dbId}:{$dbDiskId}"], $this->keys($found));
    }

    public function testARestrictedActorFindsWhatItsAccessGroupsGrant(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $pingId = $this->insertService($hostId, 'ping');
        $diskId = $this->insertService($hostId, 'disk');
        $otherHostId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $otherPingId = $this->insertService($otherHostId, 'ping');
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId, $pingId);
        // a service row does not grant its host, nor a host row its services
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $otherHostId, $otherPingId);
        // what another Access Group grants stays hidden
        $this->grantInAclCache(self::OTHER_ACCESS_GROUP_ID, $hostId, $diskId);

        $ids = $this->ids(
            new MonitoredResourceId($hostId),
            new MonitoredResourceId($hostId, $pingId),
            new MonitoredResourceId($hostId, $diskId),
            new MonitoredResourceId($otherHostId),
            new MonitoredResourceId($otherHostId, $otherPingId),
        );

        self::assertEqualsCanonicalizing(
            ["{$hostId}:", "{$hostId}:{$pingId}", "{$otherHostId}:{$otherPingId}"],
            $this->keys($this->repository->findAccessible($ids, TestActingUsers::restricted(7))),
        );
        self::assertCount(5, $this->repository->findAccessible($ids, TestActingUsers::unrestricted()));
    }

    public function testAnActorWithoutAccessGroupFindsNothing(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId);
        $this->resourceAccess->activeAccessGroupIds = new Collection([], AccessGroupId::class);
        $actor = TestActingUsers::restricted(7);

        self::assertCount(0, $this->repository->findAccessible($this->ids(new MonitoredResourceId($hostId)), $actor));
        self::assertCount(0, $this->repository->findHosts($this->criteria($actor)));
        self::assertCount(0, $this->repository->findServices($this->criteria($actor)));
    }

    public function testTheHostsListedAreTheEnabledOnesByName(): void
    {
        $bId = $this->insertHost("{$this->tag}-b", $this->pollerId);
        $aId = $this->insertHost("{$this->tag}-a", $this->pollerId);
        $this->insertHost("{$this->tag}-c", $this->pollerId, enabled: false);

        self::assertSame(["{$aId}:", "{$bId}:"], $this->keys($this->repository->findHosts($this->criteria(TestActingUsers::unrestricted()))));
        self::assertSame(
            ["{$bId}:", "{$aId}:"],
            $this->keys($this->repository->findHosts($this->criteria(TestActingUsers::unrestricted())->withSort('name', SortDirectionEnum::DESC))),
        );
    }

    public function testTheTechnicalHostsAreNotListed(): void
    {
        $this->insertHost("_Module_Meta{$this->tag}", $this->pollerId);
        $this->insertHost("_Module_BAM_{$this->tag}", $this->pollerId);
        // only the `_Module_` prefix makes a technical host, its underscores taken literally
        $lookalikeId = $this->insertHost("xModulex{$this->tag}", $this->pollerId);
        $hostId = $this->insertHost("web_Module_{$this->tag}", $this->pollerId);

        self::assertSame(
            ["{$hostId}:", "{$lookalikeId}:"],
            $this->keys($this->repository->findHosts(MonitoredResourceCriteria::forActor(TestActingUsers::unrestricted())->withName($this->tag))),
        );
    }

    public function testTheHostsListedAreFilteredByNameWithWildcardsTakenLiterally(): void
    {
        $percentId = $this->insertHost("{$this->tag}-100%", $this->pollerId);
        $this->insertHost("{$this->tag}-1000", $this->pollerId);
        $underscoreId = $this->insertHost("{$this->tag}-a_b", $this->pollerId);
        $this->insertHost("{$this->tag}-axb", $this->pollerId);

        self::assertSame(["{$percentId}:"], $this->keys($this->repository->findHosts(MonitoredResourceCriteria::forActor(TestActingUsers::unrestricted())->withName("{$this->tag}-100%"))));
        self::assertSame(["{$underscoreId}:"], $this->keys($this->repository->findHosts(MonitoredResourceCriteria::forActor(TestActingUsers::unrestricted())->withName("{$this->tag}-a_b"))));
    }

    public function testARestrictedActorListsTheHostsItsAccessGroupsGrant(): void
    {
        $grantedId = $this->insertHost("{$this->tag}-a", $this->pollerId);
        $serviceOnlyId = $this->insertHost("{$this->tag}-b", $this->pollerId);
        $otherGroupId = $this->insertHost("{$this->tag}-c", $this->pollerId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $grantedId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $serviceOnlyId, $this->insertService($serviceOnlyId, 'ping'));
        $this->grantInAclCache(self::OTHER_ACCESS_GROUP_ID, $otherGroupId);

        self::assertSame(["{$grantedId}:"], $this->keys($this->repository->findHosts($this->criteria(TestActingUsers::restricted(7)))));
    }

    public function testTheServicesListedAreTheEnabledOnesOfEnabledHostsByHostThenServiceName(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $dbId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $offId = $this->insertHost("{$this->tag}-off", $this->pollerId, enabled: false);
        $webPingId = $this->insertService($webId, 'ping', displayName: 'Ping');
        $webDiskId = $this->insertService($webId, 'disk', displayName: 'Disk');
        $dbPingId = $this->insertService($dbId, 'ping', displayName: 'Ping');
        $this->insertService($dbId, 'cpu', displayName: 'Cpu', enabled: false);
        $this->insertService($offId, 'ping', displayName: 'Ping');

        self::assertSame(
            ["{$dbId}:{$dbPingId}", "{$webId}:{$webDiskId}", "{$webId}:{$webPingId}"],
            $this->keys($this->repository->findServices($this->criteria(TestActingUsers::unrestricted()))),
        );
        self::assertSame(
            ["{$webId}:{$webPingId}", "{$webId}:{$webDiskId}", "{$dbId}:{$dbPingId}"],
            $this->keys($this->repository->findServices($this->criteria(TestActingUsers::unrestricted())->withSort('name', SortDirectionEnum::DESC))),
        );
    }

    public function testTheServicesListedAreFilteredOnTheHostNameOrTheServiceName(): void
    {
        // The name filter is the only one, so every value it is given holds the tag: rows other tests leave never match.
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $dbId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $webPingId = $this->insertService($webId, "check_ping_{$this->tag}", displayName: "Ping {$this->tag}");
        $dbPingId = $this->insertService($dbId, "check_ping_{$this->tag}", displayName: "Ping {$this->tag}");
        $underscoreId = $this->insertService($dbId, 'a', displayName: "a_b {$this->tag}");
        $this->insertService($dbId, 'b', displayName: "axb {$this->tag}");

        $byName = fn (string $name): array => $this->keys($this->repository->findServices(MonitoredResourceCriteria::forActor(TestActingUsers::unrestricted())->withName($name)));

        self::assertSame(["{$webId}:{$webPingId}"], $byName("{$this->tag}-web"));
        self::assertSame(["{$dbId}:{$dbPingId}", "{$webId}:{$webPingId}"], $byName("Ping {$this->tag}"));
        // the service name is its display name, not its technical description
        self::assertSame([], $byName("check_ping_{$this->tag}"));
        // an underscore is taken literally: unescaped, it would match "axb" too
        self::assertSame(["{$dbId}:{$underscoreId}"], $byName("a_b {$this->tag}"));
    }

    public function testARestrictedActorListsTheServicesItsAccessGroupsGrant(): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $grantedId = $this->insertService($webId, 'ping', displayName: 'a');
        $hostRowOnlyId = $this->insertService($webId, 'disk', displayName: 'b');
        $otherGroupId = $this->insertService($webId, 'cpu', displayName: 'c');
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $webId, $grantedId);
        $this->grantInAclCache(self::OTHER_ACCESS_GROUP_ID, $webId, $otherGroupId);

        self::assertSame(["{$webId}:{$grantedId}"], $this->keys($this->repository->findServices($this->criteria(TestActingUsers::restricted(7)))));
        self::assertCount(3, $this->repository->findServices($this->criteria(TestActingUsers::unrestricted())));
        self::assertNotContains("{$webId}:{$hostRowOnlyId}", $this->keys($this->repository->findServices($this->criteria(TestActingUsers::restricted(7)))));
    }

    public function testAPageHoldsItsShareAndCountsThemAll(): void
    {
        $ids = [];
        foreach (['a', 'b', 'c', 'd', 'e'] as $suffix) {
            $ids[] = $this->insertHost("{$this->tag}-{$suffix}", $this->pollerId);
        }
        $webId = $ids[0];
        $services = [];
        foreach (['a', 'b', 'c'] as $name) {
            $services[] = $this->insertService($webId, $name, displayName: $name);
        }

        $hosts = $this->repository->findHosts($this->criteria(TestActingUsers::unrestricted())->withPagination(new Pagination(2, 2)));
        self::assertInstanceOf(Paginator::class, $hosts);
        self::assertSame(5, $hosts->getTotalItems());
        self::assertSame(["{$ids[2]}:", "{$ids[3]}:"], $this->keys($hosts));

        $page = $this->repository->findServices($this->criteria(TestActingUsers::unrestricted())->withPagination(new Pagination(2, 2)));
        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(3, $page->getTotalItems());
        self::assertSame(["{$webId}:{$services[2]}"], $this->keys($page));
    }

    private function criteria(ActingUser $actor): MonitoredResourceCriteria
    {
        return MonitoredResourceCriteria::forActor($actor)->withName($this->tag);
    }

    /**
     * @return Collection<MonitoredResourceId>
     */
    private function ids(MonitoredResourceId ...$ids): Collection
    {
        return new Collection(array_values($ids), MonitoredResourceId::class);
    }

    /**
     * @param iterable<MonitoredResource> $resources
     *
     * @return array<string, MonitoredResource> indexed and sorted by "<host id>:<service id>"
     */
    private function indexed(iterable $resources): array
    {
        $indexed = [];
        foreach ($resources as $resource) {
            $indexed[$resource->id->hostId . ':' . $resource->id->serviceId] = $resource;
        }
        ksort($indexed);

        return $indexed;
    }

    /**
     * @param iterable<MonitoredResource> $resources
     *
     * @return list<string> "<host id>:<service id>" of each resource, in order
     */
    private function keys(iterable $resources): array
    {
        $keys = [];
        foreach ($resources as $resource) {
            $keys[] = $resource->id->hostId . ':' . $resource->id->serviceId;
        }

        return $keys;
    }
}
