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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalServiceGroupRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceGroupTransformer;
use App\Security\Domain\Service\AccessScopeResolver;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Tests\App\MonitoringConfiguration\Infrastructure\ServiceGroupFixtures;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Webmozart\Assert\Assert;

final class DbalServiceGroupRepositoryRemoveTest extends KernelTestCase
{
    use ServiceGroupFixtures;

    private DbalServiceGroupRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalServiceGroupRepository($connection, new ServiceGroupTransformer(), new AccessScopeResolver(new FakeResourceAccessRepository()));
        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItDeletesTheGroupWithEveryRowRelatingToItAndLeavesAnotherGroupAlone(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $otherId = $this->insertServiceGroupRow('db');
        $hostId = $this->insertHost('h');
        $serviceId = $this->insertService('HTTP');
        $metaId = $this->insertService('meta', register: '2');
        $hostGroupId = $this->insertHostGroup('hg');
        $hostTemplateId = $this->insertHost('tpl', register: '0');
        $serviceTemplateId = $this->insertService('tpl', register: '0');
        $resourceId = $this->insertRow('acl_resources', ['acl_res_name' => "res-{$this->tag}", 'acl_res_alias' => 'res', 'acl_res_activate' => '1']);
        foreach ([$id, $otherId] as $groupId) {
            $this->linkServiceGroup($groupId, $hostId, $serviceId);
            $this->linkServiceGroup($groupId, $hostId, $metaId);
            $this->linkServiceGroup($groupId, null, $serviceId, $hostGroupId);
            $this->linkServiceGroup($groupId, $hostTemplateId, $serviceTemplateId);
            $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $resourceId, 'sg_id' => $groupId]);
        }

        $this->repository->remove($this->load($id));

        self::assertNull($this->repository->findOne(new ServiceGroupId($id), TestActingUsers::unrestricted()));
        foreach ([[$id, 0], [$otherId, 1]] as [$groupId, $count]) {
            self::assertSame($count, $this->rowCount('SELECT COUNT(*) FROM servicegroup WHERE sg_id = ?', [$groupId]));
            self::assertSame(4 * $count, $this->rowCount('SELECT COUNT(*) FROM servicegroup_relation WHERE servicegroup_sg_id = ?', [$groupId]));
            self::assertSame($count, $this->rowCount('SELECT COUNT(*) FROM acl_resources_sg_relations WHERE sg_id = ?', [$groupId]));
        }
    }

    public function testItDeletesEveryDependencyItWasTheLastParentGroupOfAndKeepsTheOthers(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $otherId = $this->insertServiceGroupRow('db');
        $onlyParentIds = [$this->insertDependency('only-a'), $this->insertDependency('only-b')];
        $sharedParentId = $this->insertDependency('shared');
        $childOnlyId = $this->insertDependency('child');
        $unrelatedId = $this->insertDependency('unrelated');
        foreach ($onlyParentIds as $dependencyId) {
            $this->linkDependency('Parent', $dependencyId, $id);
            $this->linkDependency('Child', $dependencyId, $otherId);
        }
        $this->linkDependency('Parent', $sharedParentId, $id);
        $this->linkDependency('Parent', $sharedParentId, $otherId);
        $this->linkDependency('Parent', $childOnlyId, $otherId);
        $this->linkDependency('Child', $childOnlyId, $id);
        $this->linkDependency('Parent', $unrelatedId, $otherId);

        $this->repository->remove($this->load($id));

        self::assertSame(
            [$sharedParentId, $childOnlyId, $unrelatedId],
            $this->intColumn(
                'SELECT dep_id FROM dependency WHERE dep_id IN (?, ?, ?, ?, ?) ORDER BY dep_id',
                [...$onlyParentIds, $sharedParentId, $childOnlyId, $unrelatedId],
            ),
        );
        self::assertSame(
            [$otherId],
            $this->intColumn('SELECT servicegroup_sg_id FROM dependency_servicegroupParent_relation WHERE dependency_dep_id = ?', [$sharedParentId]),
        );
        self::assertSame(0, $this->rowCount('SELECT COUNT(*) FROM dependency_servicegroupChild_relation WHERE dependency_dep_id = ?', [$childOnlyId]));
    }

    private function load(int $id): ServiceGroup
    {
        $group = $this->repository->findOne(new ServiceGroupId($id), TestActingUsers::unrestricted());
        Assert::isInstanceOf($group, ServiceGroup::class);

        return $group;
    }

    private function insertDependency(string $name): int
    {
        return $this->insertRow('dependency', ['dep_name' => "{$name}-{$this->tag}", 'dep_description' => $name]);
    }

    /**
     * @param 'Parent'|'Child' $side
     */
    private function linkDependency(string $side, int $dependencyId, int $serviceGroupId): void
    {
        $this->connection->insert("dependency_servicegroup{$side}_relation", ['dependency_dep_id' => $dependencyId, 'servicegroup_sg_id' => $serviceGroupId]);
    }

    /**
     * @param list<int> $parameters
     *
     * @return list<int>
     */
    private function intColumn(string $sql, array $parameters): array
    {
        $values = $this->connection->fetchFirstColumn($sql, $parameters);
        Assert::allIntegerish($values);

        return array_map(static fn (mixed $value): int => (int) $value, $values);
    }

    /**
     * @param list<int> $parameters
     */
    private function rowCount(string $sql, array $parameters): int
    {
        $value = $this->connection->fetchOne($sql, $parameters);
        Assert::integerish($value);

        return (int) $value;
    }
}
