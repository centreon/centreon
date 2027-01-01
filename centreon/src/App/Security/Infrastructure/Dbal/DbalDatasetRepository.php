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

namespace App\Security\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\DatasetFilter;
use App\Security\Domain\Aggregate\DatasetFilterId;
use App\Security\Domain\Aggregate\DatasetId;
use App\Security\Domain\Repository\DatasetRepository;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type FilterRowTypeAlias = array{
 *     id: int|string,
 *     acl_resource_id: int|string,
 *     acl_res_name: ?string,
 *     acl_group_id: int|string,
 *     type: ?string,
 *     resource_ids: ?string,
 *     parent_id: int|string|null,
 * }
 */
final readonly class DbalDatasetRepository extends DbalRepository implements DatasetRepository
{
    /**
     * @param TransformerInterface<FilterRowTypeAlias, DatasetFilter> $filterTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: DatasetFilterTransformer::class)]
        private TransformerInterface $filterTransformer,
    ) {
    }

    public function unlinkServiceGroup(ServiceGroupId $serviceGroupId): void
    {
        $qb = $this->connection->createQueryBuilder();
        $holders = $this->connection->createQueryBuilder()
            ->select('arsr.acl_res_id')
            ->from('acl_resources_sg_relations', 'arsr')
            ->where($qb->expr()->eq('arsr.sg_id', $qb->createNamedParameter($serviceGroupId->value, ParameterType::INTEGER)));
        $qb->update('acl_resources')
            ->set('changed', '1')
            ->where($qb->expr()->in('acl_res_id', $holders->getSQL()))
            ->executeStatement();
        $this->connection->delete('acl_resources_sg_relations', ['sg_id' => $serviceGroupId->value], ['sg_id' => ParameterType::INTEGER]);
    }

    public function unlinkServiceGroupExceptFromRules(ServiceGroupId $serviceGroupId, Collection $keptRuleIds): void
    {
        $keptIds = array_values(array_map(static fn (AccessGroupId $id): int => $id->value, $keptRuleIds->toArray()));
        if ($keptIds === []) {
            $this->unlinkServiceGroup($serviceGroupId);

            return;
        }

        $qb = $this->connection->createQueryBuilder();
        $serviceGroupIdParameter = $qb->createNamedParameter($serviceGroupId->value, ParameterType::INTEGER);
        $keptRuleIdsParameter = $qb->createNamedParameter($keptIds, ArrayParameterType::INTEGER);
        $holders = $this->connection->createQueryBuilder()
            ->select('arsr.acl_res_id')
            ->from('acl_resources_sg_relations', 'arsr')
            ->where("arsr.sg_id = {$serviceGroupIdParameter}")
            ->andWhere("NOT EXISTS (
                SELECT 1 FROM acl_res_group_relations argr
                WHERE argr.acl_res_id = arsr.acl_res_id AND argr.acl_group_id IN ({$keptRuleIdsParameter})
            )");
        $qb->update('acl_resources')
            ->set('changed', '1')
            ->where($qb->expr()->in('acl_res_id', $holders->getSQL()))
            ->executeStatement();

        $qb = $this->connection->createQueryBuilder();
        $serviceGroupIdParameter = $qb->createNamedParameter($serviceGroupId->value, ParameterType::INTEGER);
        $keptRuleIdsParameter = $qb->createNamedParameter($keptIds, ArrayParameterType::INTEGER);
        $qb->delete('acl_resources_sg_relations')
            ->where("sg_id = {$serviceGroupIdParameter}")
            ->andWhere("NOT EXISTS (
                SELECT 1 FROM acl_res_group_relations argr
                WHERE argr.acl_res_id = acl_resources_sg_relations.acl_res_id AND argr.acl_group_id IN ({$keptRuleIdsParameter})
            )")
            ->executeStatement();
    }

    public function findFiltersByRule(AccessGroupId $ruleId): Collection
    {
        $qb = $this->filtersQuery();
        // Locked until the command's transaction ends: a filter's resource_ids is rewritten from what was read, and a
        // concurrent write must wait to read the stored value instead of overwriting it. The rule's foreign key index
        // keeps the lock to its own filters.
        $qb->where($qb->expr()->eq('df.acl_group_id', $qb->createNamedParameter($ruleId->value, ParameterType::INTEGER)))
            ->orderBy('df.acl_resource_id', 'DESC')
            ->addOrderBy('df.id')
            ->forUpdate();

        return $this->filters($qb);
    }

    public function findServiceGroupFilters(): Collection
    {
        $qb = $this->filtersQuery();
        $qb->where($qb->expr()->eq('df.type', $qb->createNamedParameter(DatasetFilter::SERVICE_GROUP_TYPE)))
            ->andWhere($qb->expr()->isNotNull('df.acl_group_id'))
            ->orderBy('df.id');

        return $this->filters($qb);
    }

    public function linkServiceGroup(DatasetId $datasetId, ServiceGroupId $serviceGroupId): void
    {
        // No unique key on the table: a kept link must not be stored twice.
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from('acl_resources_sg_relations')
            ->where($qb->expr()->eq('sg_id', $qb->createNamedParameter($serviceGroupId->value, ParameterType::INTEGER)))
            ->andWhere($qb->expr()->eq('acl_res_id', $qb->createNamedParameter($datasetId->value, ParameterType::INTEGER)))
            ->setMaxResults(1);
        if ($qb->executeQuery()->fetchOne() === false) {
            $this->connection->insert(
                'acl_resources_sg_relations',
                ['sg_id' => $serviceGroupId->value, 'acl_res_id' => $datasetId->value],
                ['sg_id' => ParameterType::INTEGER, 'acl_res_id' => ParameterType::INTEGER],
            );
        }
        $this->connection->update(
            'acl_resources',
            ['changed' => 1],
            ['acl_res_id' => $datasetId->value],
            ['changed' => ParameterType::INTEGER, 'acl_res_id' => ParameterType::INTEGER],
        );
    }

    public function updateFilterResourceIds(DatasetFilterId $filterId, string $resourceIds): void
    {
        $this->connection->update(
            'dataset_filters',
            ['resource_ids' => $resourceIds],
            ['id' => $filterId->value],
            ['resource_ids' => ParameterType::STRING, 'id' => ParameterType::INTEGER],
        );
    }

    public function addServiceGroupDataset(AccessGroupId $ruleId, string $name, ServiceGroupId $serviceGroupId): DatasetId
    {
        $this->connection->insert('acl_resources', [
            'acl_res_name' => $name,
            'all_hosts' => '0',
            'all_hostgroups' => '0',
            'all_servicegroups' => '0',
            // Not left to the column default, '1' (every image folder) on a fresh install.
            'all_image_folders' => '0',
            'acl_res_activate' => '1',
            'changed' => 1,
            'cloud_specific' => 1,
        ]);
        $datasetId = new DatasetId((int) $this->connection->lastInsertId());

        $this->connection->insert(
            'acl_res_group_relations',
            ['acl_res_id' => $datasetId->value, 'acl_group_id' => $ruleId->value],
            ['acl_res_id' => ParameterType::INTEGER, 'acl_group_id' => ParameterType::INTEGER],
        );
        $this->linkServiceGroup($datasetId, $serviceGroupId);
        $this->connection->insert(
            'dataset_filters',
            [
                'type' => DatasetFilter::SERVICE_GROUP_TYPE,
                'acl_resource_id' => $datasetId->value,
                'acl_group_id' => $ruleId->value,
                'resource_ids' => (string) $serviceGroupId->value,
            ],
            ['acl_resource_id' => ParameterType::INTEGER, 'acl_group_id' => ParameterType::INTEGER],
        );

        return $datasetId;
    }

    public function deleteDataset(DatasetId $datasetId): void
    {
        $qb = $this->connection->createQueryBuilder();
        $rules = $this->connection->createQueryBuilder()
            ->select('argr.acl_group_id')
            ->from('acl_res_group_relations', 'argr')
            ->where($qb->expr()->eq('argr.acl_res_id', $qb->createNamedParameter($datasetId->value, ParameterType::INTEGER)));
        $qb->update('acl_groups')
            ->set('acl_group_changed', '1')
            ->where($qb->expr()->in('acl_group_id', $rules->getSQL()))
            ->executeStatement();
        $this->connection->delete('acl_resources', ['acl_res_id' => $datasetId->value], ['acl_res_id' => ParameterType::INTEGER]);
    }

    private function filtersQuery(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('df.id', 'df.acl_resource_id', 'ar.acl_res_name', 'df.acl_group_id', 'df.type', 'df.resource_ids', 'df.parent_id')
            ->from('dataset_filters', 'df')
            ->innerJoin('df', 'acl_resources', 'ar', 'ar.acl_res_id = df.acl_resource_id');
    }

    /**
     * @return Collection<DatasetFilter>
     */
    private function filters(QueryBuilder $qb): Collection
    {
        /** @var list<FilterRowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(array_map($this->filterTransformer->transform(...), $rows), DatasetFilter::class);
    }
}
