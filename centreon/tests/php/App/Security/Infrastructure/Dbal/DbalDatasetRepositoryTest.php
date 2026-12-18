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
use App\Security\Domain\Aggregate\DatasetFilter;
use App\Security\Domain\Aggregate\DatasetFilterId;
use App\Security\Domain\Aggregate\DatasetId;
use App\Security\Infrastructure\Dbal\DatasetFilterTransformer;
use App\Security\Infrastructure\Dbal\DbalDatasetRepository;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DbalDatasetRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalDatasetRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalDatasetRepository($this->connection, new DatasetFilterTransformer());
    }

    public function testUnlinkingAServiceGroupRemovesItFromEveryAclResourceOnly(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $otherGroupId = $this->insertServiceGroup();
        $ruleId = $this->insertRule();
        $datasetId = $this->insertDataset($ruleId);
        $onPremiseResourceId = $this->insertAclResource(cloudSpecific: false);
        $this->linkServiceGroup($datasetId, $serviceGroupId);
        $this->linkServiceGroup($onPremiseResourceId, $serviceGroupId);
        $this->linkServiceGroup($datasetId, $otherGroupId);

        $this->repository->unlinkServiceGroup(new ServiceGroupId($serviceGroupId));

        self::assertSame([], $this->resourceIdsOf($serviceGroupId));
        self::assertSame([$datasetId], $this->resourceIdsOf($otherGroupId));
    }

    public function testUnlinkingAServiceGroupFlagsTheAclResourcesThatHeldItOnly(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $ruleId = $this->insertRule();
        $datasetId = $this->insertDataset($ruleId);
        $onPremiseResourceId = $this->insertAclResource(cloudSpecific: false);
        $otherDatasetId = $this->insertDataset($ruleId);
        $this->linkServiceGroup($datasetId, $serviceGroupId);
        $this->linkServiceGroup($onPremiseResourceId, $serviceGroupId);

        $this->repository->unlinkServiceGroup(new ServiceGroupId($serviceGroupId));

        self::assertSame(1, $this->changedFlagOf($datasetId));
        self::assertSame(1, $this->changedFlagOf($onPremiseResourceId));
        self::assertSame(0, $this->changedFlagOf($otherDatasetId));
    }

    public function testUnlinkingAServiceGroupExceptFromRulesKeepsTheLinksOfTheirDatasetsUnflagged(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $keptRuleId = $this->insertRule();
        $leftRuleId = $this->insertRule();
        $keptDatasetId = $this->insertDataset($keptRuleId);
        $leftDatasetId = $this->insertDataset($leftRuleId);
        $onPremiseResourceId = $this->insertAclResource(cloudSpecific: false);
        foreach ([$keptDatasetId, $leftDatasetId, $onPremiseResourceId] as $resourceId) {
            $this->linkServiceGroup($resourceId, $serviceGroupId);
        }

        $this->repository->unlinkServiceGroupExceptFromRules(
            new ServiceGroupId($serviceGroupId),
            new Collection([new AccessGroupId($keptRuleId)], AccessGroupId::class),
        );

        self::assertSame([$keptDatasetId], $this->resourceIdsOf($serviceGroupId));
        self::assertSame([0, 1, 1], [$this->changedFlagOf($keptDatasetId), $this->changedFlagOf($leftDatasetId), $this->changedFlagOf($onPremiseResourceId)]);
    }

    public function testUnlinkingAServiceGroupExceptFromNoRuleUnlinksItEverywhere(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $this->linkServiceGroup($this->insertDataset($this->insertRule()), $serviceGroupId);

        $this->repository->unlinkServiceGroupExceptFromRules(new ServiceGroupId($serviceGroupId), new Collection([], AccessGroupId::class));

        self::assertSame([], $this->resourceIdsOf($serviceGroupId));
    }

    public function testLinkingAServiceGroupTwiceStoresOneLink(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $datasetId = $this->insertDataset($this->insertRule());

        $this->repository->linkServiceGroup(new DatasetId($datasetId), new ServiceGroupId($serviceGroupId));
        $this->repository->linkServiceGroup(new DatasetId($datasetId), new ServiceGroupId($serviceGroupId));

        self::assertSame([$datasetId], $this->resourceIdsOf($serviceGroupId));
    }

    public function testItReadsTheFiltersOfARuleHighestDatasetFirst(): void
    {
        $ruleId = $this->insertRule();
        $otherRuleId = $this->insertRule();
        $olderDatasetId = $this->insertDataset($ruleId, 'dataset_for_rule_x_1');
        $newerDatasetId = $this->insertDataset($ruleId, null);
        $olderFilterId = $this->insertFilter($olderDatasetId, $ruleId, 'servicegroup', '3,4');
        $parentFilterId = $this->insertFilter($newerDatasetId, $ruleId, 'hostgroup', '1');
        $childFilterId = $this->insertFilter($newerDatasetId, $ruleId, 'host', null, parentId: $parentFilterId);
        $this->insertFilter($this->insertDataset($otherRuleId), $otherRuleId, 'servicegroup', '3');
        $this->connection->insert('dataset_filters', ['type' => 'servicegroup', 'acl_group_id' => $ruleId, 'resource_ids' => '9']);

        $filters = $this->repository->findFiltersByRule(new AccessGroupId($ruleId));

        self::assertSame(
            [
                [$parentFilterId, $newerDatasetId, null, $ruleId, 'hostgroup', '1', null],
                [$childFilterId, $newerDatasetId, null, $ruleId, 'host', null, $parentFilterId],
                [$olderFilterId, $olderDatasetId, 'dataset_for_rule_x_1', $ruleId, 'servicegroup', '3,4', null],
            ],
            $this->describe($filters->toArray()),
        );
    }

    public function testItReadsTheServiceGroupFiltersOfEveryRule(): void
    {
        $ruleId = $this->insertRule();
        $otherRuleId = $this->insertRule();
        $datasetId = $this->insertDataset($ruleId, 'dataset_for_rule_x_1');
        $otherDatasetId = $this->insertDataset($otherRuleId, null);
        $parentFilterId = $this->insertFilter($datasetId, $ruleId, 'hostgroup', '1');
        $childFilterId = $this->insertFilter($datasetId, $ruleId, 'servicegroup', '3', parentId: $parentFilterId);
        $otherFilterId = $this->insertFilter($otherDatasetId, $otherRuleId, 'servicegroup', '');
        $this->connection->insert('dataset_filters', ['type' => 'servicegroup', 'acl_group_id' => $ruleId, 'resource_ids' => '9']);
        $this->connection->insert('dataset_filters', ['type' => 'servicegroup', 'acl_resource_id' => $datasetId, 'resource_ids' => '9']);

        $filters = array_filter(
            $this->repository->findServiceGroupFilters()->toArray(),
            static fn (DatasetFilter $filter): bool => \in_array($filter->ruleId->value, [$ruleId, $otherRuleId], true),
        );

        self::assertSame(
            [
                [$childFilterId, $datasetId, 'dataset_for_rule_x_1', $ruleId, 'servicegroup', '3', $parentFilterId],
                [$otherFilterId, $otherDatasetId, null, $otherRuleId, 'servicegroup', '', null],
            ],
            $this->describe($filters),
        );
    }

    public function testARuleWithoutFilterHasNone(): void
    {
        self::assertCount(0, $this->repository->findFiltersByRule(new AccessGroupId($this->insertRule())));
    }

    public function testItLinksAServiceGroupToADataset(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $datasetId = $this->insertDataset($this->insertRule());

        $otherDatasetId = $this->insertDataset($this->insertRule());

        $this->repository->linkServiceGroup(new DatasetId($datasetId), new ServiceGroupId($serviceGroupId));

        self::assertSame([$datasetId], $this->resourceIdsOf($serviceGroupId));
        self::assertSame(1, $this->changedFlagOf($datasetId));
        self::assertSame(0, $this->changedFlagOf($otherDatasetId));
    }

    public function testItRewritesTheResourceIdsOfOneFilterOnly(): void
    {
        $ruleId = $this->insertRule();
        $datasetId = $this->insertDataset($ruleId);
        $filterId = $this->insertFilter($datasetId, $ruleId, 'servicegroup', '3');
        $otherFilterId = $this->insertFilter($datasetId, $ruleId, 'servicegroup', '3');

        $this->repository->updateFilterResourceIds(new DatasetFilterId($filterId), '3,7');

        self::assertSame('3,7', $this->resourceIdsOfFilter($filterId));
        self::assertSame('3', $this->resourceIdsOfFilter($otherFilterId));
    }

    public function testItCreatesADatasetOfTheRuleHoldingTheServiceGroup(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $ruleId = $this->insertRule();
        $name = 'dataset_for_rule_' . $ruleId . '_3';

        $datasetId = $this->repository->addServiceGroupDataset(new AccessGroupId($ruleId), $name, new ServiceGroupId($serviceGroupId))->value;

        self::assertSame(
            [
                'acl_res_name' => $name,
                'all_hosts' => '0',
                'all_hostgroups' => '0',
                'all_servicegroups' => '0',
                'all_image_folders' => 0,
                'acl_res_activate' => '1',
                'changed' => 1,
                'cloud_specific' => 1,
            ],
            $this->fetchRow(
                'SELECT acl_res_name, all_hosts, all_hostgroups, all_servicegroups, CAST(all_image_folders AS SIGNED) AS all_image_folders,'
                . ' acl_res_activate, CAST(changed AS SIGNED) AS changed, CAST(cloud_specific AS SIGNED) AS cloud_specific'
                . ' FROM acl_resources WHERE acl_res_id = ?',
                $datasetId,
            ),
        );
        self::assertSame([$ruleId], $this->ids('SELECT acl_group_id FROM acl_res_group_relations WHERE acl_res_id = ?', $datasetId));
        self::assertSame([$datasetId], $this->resourceIdsOf($serviceGroupId));
        self::assertSame(
            [['parent_id' => null, 'type' => 'servicegroup', 'acl_group_id' => $ruleId, 'resource_ids' => (string) $serviceGroupId]],
            $this->connection->fetchAllAssociative(
                'SELECT parent_id, type, CAST(acl_group_id AS SIGNED) AS acl_group_id, resource_ids FROM dataset_filters WHERE acl_resource_id = ?',
                [$datasetId],
            ),
        );
    }

    public function testDeletingADatasetDeletesItsFiltersAndLinksOnly(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $ruleId = $this->insertRule();
        $datasetId = $this->insertDataset($ruleId);
        $otherDatasetId = $this->insertDataset($ruleId);
        $this->insertFilter($datasetId, $ruleId, 'servicegroup', (string) $serviceGroupId);
        $otherFilterId = $this->insertFilter($otherDatasetId, $ruleId, 'servicegroup', (string) $serviceGroupId);
        $this->linkServiceGroup($datasetId, $serviceGroupId);
        $this->linkServiceGroup($otherDatasetId, $serviceGroupId);
        $otherRuleId = $this->insertRule();
        $this->connection->update('acl_groups', ['acl_group_changed' => 0], ['acl_group_id' => $ruleId]);
        $this->connection->update('acl_groups', ['acl_group_changed' => 0], ['acl_group_id' => $otherRuleId]);

        $this->repository->deleteDataset(new DatasetId($datasetId));

        self::assertSame([1], $this->ids('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', $ruleId));
        self::assertSame([0], $this->ids('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', $otherRuleId));

        self::assertSame([], $this->ids('SELECT acl_res_id FROM acl_resources WHERE acl_res_id = ?', $datasetId));
        self::assertSame([$otherDatasetId], $this->ids('SELECT acl_res_id FROM acl_res_group_relations WHERE acl_group_id = ?', $ruleId));
        self::assertSame([$otherFilterId], $this->ids('SELECT id FROM dataset_filters WHERE acl_group_id = ?', $ruleId));
        self::assertSame([$otherDatasetId], $this->resourceIdsOf($serviceGroupId));
    }

    /**
     * @param array<DatasetFilter> $filters
     *
     * @return list<array{int, int, ?string, int, ?string, ?string}>
     */
    private function describe(array $filters): array
    {
        return array_values(array_map(
            static fn (DatasetFilter $filter): array => [
                $filter->id->value,
                $filter->datasetId->value,
                $filter->datasetName,
                $filter->ruleId->value,
                $filter->type,
                $filter->resourceIds,
                $filter->parentId?->value,
            ],
            $filters,
        ));
    }

    /**
     * @return list<int>
     */
    private function resourceIdsOf(int $serviceGroupId): array
    {
        return $this->ids('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ? ORDER BY acl_res_id', $serviceGroupId);
    }

    /**
     * @return list<int>
     */
    private function ids(string $sql, int $parameter): array
    {
        /** @var list<int|string> $values */
        $values = $this->connection->fetchFirstColumn($sql, [$parameter]);

        return array_map(static fn (int|string $value): int => (int) $value, $values);
    }

    private function changedFlagOf(int $resourceId): int
    {
        return $this->ids('SELECT COALESCE(changed, 0) FROM acl_resources WHERE acl_res_id = ?', $resourceId)[0];
    }

    private function resourceIdsOfFilter(int $filterId): mixed
    {
        return $this->connection->fetchOne('SELECT resource_ids FROM dataset_filters WHERE id = ?', [$filterId]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchRow(string $sql, int $id): array
    {
        $row = $this->connection->fetchAssociative($sql, [$id]);
        self::assertIsArray($row);

        return $row;
    }

    private function insertServiceGroup(): int
    {
        $this->connection->insert('servicegroup', ['sg_name' => 'sg-' . Uuid::v4()->toRfc4122()]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertRule(): int
    {
        $name = 'rule-' . Uuid::v4()->toRfc4122();
        $this->connection->insert('acl_groups', ['acl_group_name' => $name, 'acl_group_alias' => $name, 'acl_group_activate' => '1', 'cloud_specific' => 1]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertAclResource(bool $cloudSpecific = true, ?string $name = null): int
    {
        $this->connection->insert('acl_resources', ['acl_res_name' => $name, 'acl_res_activate' => '1', 'changed' => 0, 'cloud_specific' => $cloudSpecific ? 1 : 0]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertDataset(int $ruleId, ?string $name = 'dataset'): int
    {
        $datasetId = $this->insertAclResource(name: $name);
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $datasetId, 'acl_group_id' => $ruleId]);

        return $datasetId;
    }

    private function insertFilter(int $datasetId, int $ruleId, string $type, ?string $resourceIds, ?int $parentId = null): int
    {
        $this->connection->insert('dataset_filters', [
            'parent_id' => $parentId,
            'type' => $type,
            'acl_resource_id' => $datasetId,
            'acl_group_id' => $ruleId,
            'resource_ids' => $resourceIds,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function linkServiceGroup(int $resourceId, int $serviceGroupId): void
    {
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $resourceId, 'sg_id' => $serviceGroupId]);
    }
}
