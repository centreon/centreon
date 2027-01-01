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

namespace Tests\App\Security\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Infrastructure\Dbal\DbalAccessGroupRepository;
use App\Security\Infrastructure\Dbal\DbalResourceAccessRepository;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Webmozart\Assert\Assert;

final class DbalResourceAccessRepositoryServiceGroupTest extends KernelTestCase
{
    private Connection $connection;

    private DbalResourceAccessRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');

        $this->repository = new DbalResourceAccessRepository($this->connection, $realTimeConnection, new DbalAccessGroupRepository($this->connection));
    }

    public function testTheGroupJoinsEachActiveResourceOfTheAccessGroupsOnce(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $groupA = $this->insertAccessGroup();
        $groupB = $this->insertAccessGroup();
        $otherGroup = $this->insertAccessGroup();
        $shared = $this->insertResource([$groupA, $groupB]);
        $ownA = $this->insertResource([$groupA]);
        $inactive = $this->insertResource([$groupA], active: false);
        $other = $this->insertResource([$otherGroup]);

        self::assertSame(2, $this->repository->grantServiceGroupAccess(new ServiceGroupId($serviceGroupId), $this->ids($groupA, $groupB)));
        self::assertSame([$shared, $ownA], $this->resourcesOf($serviceGroupId));
        self::assertNotContains($inactive, $this->resourcesOf($serviceGroupId));
        self::assertNotContains($other, $this->resourcesOf($serviceGroupId));
    }

    public function testAnAccessGroupWithoutActiveResourceGivesTheGroupNone(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $group = $this->insertAccessGroup();
        $this->insertResource([$group], active: false);

        self::assertSame(0, $this->repository->grantServiceGroupAccess(new ServiceGroupId($serviceGroupId), $this->ids($group)));
        self::assertSame([], $this->resourcesOf($serviceGroupId));
    }

    public function testTheResourcesGivenTheGroupAreFlaggedForEveryAccessGroupUsingThem(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $creatorGroup = $this->insertAccessGroup();
        $sharingGroup = $this->insertAccessGroup();
        $shared = $this->insertResource([$creatorGroup, $sharingGroup]);
        $other = $this->insertResource([$sharingGroup]);

        $this->repository->grantServiceGroupAccess(new ServiceGroupId($serviceGroupId), $this->ids($creatorGroup));

        self::assertSame(1, $this->changedOf($shared));
        self::assertSame(0, $this->changedOf($other));
    }

    public function testFlaggingTheHoldersOfAGroupFlagsTheResourcesListingItOrGrantingAllGroupsAndGrantsNothing(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $group = $this->insertAccessGroup();
        $listing = $this->insertResource([$group]);
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $listing, 'sg_id' => $serviceGroupId]);
        $allGroups = $this->insertResource([$group], allServiceGroups: true);
        $other = $this->insertResource([$group]);
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $other, 'sg_id' => $this->insertServiceGroup()]);

        $this->repository->flagResourcesHoldingServiceGroup(new ServiceGroupId($serviceGroupId));

        self::assertSame(1, $this->changedOf($listing));
        self::assertSame(1, $this->changedOf($allGroups));
        self::assertSame(0, $this->changedOf($other));
        self::assertSame([$listing], $this->resourcesOf($serviceGroupId));
    }

    public function testNoAccessGroupWritesNothing(): void
    {
        $serviceGroupId = $this->insertServiceGroup();

        self::assertSame(0, $this->repository->grantServiceGroupAccess(new ServiceGroupId($serviceGroupId), $this->ids()));
        self::assertSame([], $this->resourcesOf($serviceGroupId));
    }

    public function testTheCopyJoinsEveryResourceHoldingItsSourceOnce(): void
    {
        $sourceId = $this->insertServiceGroup();
        $copyId = $this->insertServiceGroup();
        $otherId = $this->insertServiceGroup();
        $accessGroupId = $this->insertAccessGroup();
        $active = $this->insertResource([$accessGroupId]);
        $inactive = $this->insertResource([$accessGroupId], active: false);
        $otherResource = $this->insertResource([$accessGroupId]);
        foreach ([$active, $inactive, $active] as $resourceId) {
            $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $resourceId, 'sg_id' => $sourceId]);
        }
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $otherResource, 'sg_id' => $otherId]);

        $this->repository->duplicateServiceGroupAccess(new ServiceGroupId($sourceId), new ServiceGroupId($copyId));

        self::assertSame([$active, $inactive], $this->resourcesOf($copyId));
        self::assertSame([$active, $active, $inactive], $this->resourcesOf($sourceId));
    }

    public function testASourceHeldByNoResourceGivesTheCopyNone(): void
    {
        $copyId = $this->insertServiceGroup();

        $this->repository->duplicateServiceGroupAccess(new ServiceGroupId($this->insertServiceGroup()), new ServiceGroupId($copyId));

        self::assertSame([], $this->resourcesOf($copyId));
    }

    /**
     * @return Collection<AccessGroupId>
     */
    private function ids(int ...$ids): Collection
    {
        return new Collection(array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), $ids), AccessGroupId::class);
    }

    /**
     * @return list<int>
     */
    private function resourcesOf(int $serviceGroupId): array
    {
        $ids = $this->connection->fetchFirstColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ? ORDER BY acl_res_id', [$serviceGroupId]);
        Assert::allIntegerish($ids);

        return array_map(static fn (mixed $id): int => (int) $id, $ids);
    }

    private function changedOf(int $resourceId): int
    {
        $changed = $this->connection->fetchOne('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$resourceId]);
        Assert::integerish($changed);

        return (int) $changed;
    }

    private function insertServiceGroup(): int
    {
        $this->connection->insert('servicegroup', ['sg_name' => 'sg-' . Uuid::v4()->toRfc4122()]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertAccessGroup(): int
    {
        $name = 'group-' . Uuid::v4()->toRfc4122();
        $this->connection->insert('acl_groups', ['acl_group_name' => $name, 'acl_group_alias' => $name, 'acl_group_activate' => '1']);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param list<int> $accessGroupIds
     */
    private function insertResource(array $accessGroupIds, bool $active = true, bool $allServiceGroups = false): int
    {
        $name = 'resource-' . Uuid::v4()->toRfc4122();
        $this->connection->insert('acl_resources', [
            'acl_res_name' => $name,
            'acl_res_alias' => $name,
            'acl_res_activate' => $active ? '1' : '0',
            'all_servicegroups' => $allServiceGroups ? '1' : '0',
            'changed' => 0,
        ]);
        $resourceId = (int) $this->connection->lastInsertId();
        foreach ($accessGroupIds as $accessGroupId) {
            $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $resourceId, 'acl_group_id' => $accessGroupId]);
        }

        return $resourceId;
    }
}
