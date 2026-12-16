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

namespace App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceGroupCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceGroupRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type RowTypeAlias = array{
 *   sg_id: int,
 *   sg_name: string,
 *   sg_alias?: string|null,
 *   sg_comment?: string|null,
 *   geo_coords?: string|null,
 *   sg_activate?: string,
 *   services?: list<array{host_id: int, service_id: int}>,
 *   service_templates?: list<array{host_id: int, service_id: int}>,
 * }
 */
final readonly class DbalServiceGroupRepository extends DbalRepository implements ServiceGroupRepository
{
    use DbalCriteriaApplierTrait;
    use RemovesEmptiedDependenciesTrait;
    public const TABLE_NAME = 'servicegroup';
    private const COLUMNS = ['sg.sg_id', 'sg.sg_name', 'sg.sg_alias', 'sg.sg_comment', 'sg.geo_coords', 'sg.sg_activate'];

    /**
     * @param TransformerInterface<RowTypeAlias, ServiceGroup> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,

        #[Autowire(service: ServiceGroupTransformer::class)]
        private TransformerInterface $transformer,

        private AccessScopeResolver $accessScopes,
    ) {
    }

    public function findAll(ServiceGroupCriteria $criteria): \IteratorAggregate&\Countable
    {
        // The acting user's scope: unrestricted for a user escaping ACL scoping or granted every service
        // group, otherwise what their ACL grants. Nothing granted gives an empty result that keeps the
        // paginator envelope.
        $scope = $criteria->accessScope($this->accessScopes->serviceGroups(...), ServiceGroupId::class);
        if ($scope->allowsNothing()) {
            return $this->emptyResult($criteria, ServiceGroup::class);
        }

        $qb = $this->createNamedGroupsQuery();
        $qb->select(...self::COLUMNS);

        if (($name = $criteria->getName()) !== null) {
            $qb->andWhere($qb->expr()->like('sg.sg_name', $qb->createNamedParameter($this->containing($name))));
        }

        if (($alias = $criteria->getAlias()) !== null) {
            $qb->andWhere($qb->expr()->like('sg.sg_alias', $qb->createNamedParameter($this->containing($alias))));
        }

        if (($nameOrAlias = $criteria->getNameOrAlias()) !== null) {
            $pattern = $qb->createNamedParameter($this->containing($nameOrAlias));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('sg.sg_name', $pattern),
                $qb->expr()->like('sg.sg_alias', $pattern),
            ));
        }

        if (($activated = $criteria->getActivated()) !== null) {
            $qb->andWhere($qb->expr()->eq('sg.sg_activate', $qb->createNamedParameter($activated ? '1' : '0')));
        }

        if (! $scope->isUnrestricted()) {
            $qb->andWhere($qb->expr()->in(
                'sg.sg_id',
                $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER)
            ));
        }

        $this->applySort($qb, 'sg', $criteria);
        // the order without a sort, and the tie-breaker that keeps pages deterministic
        $qb->addOrderBy('sg.sg_id');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            /** @var array<RowTypeAlias> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();

            return $this->createServiceGroups($rows);
        }

        $this->applyPagination($qb, $pagination);

        // total across all pages: countMatching clones $qb and strips its sort/pagination
        $count = $this->countMatching($qb, 'COUNT(sg.sg_id)');

        /** @var array<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new InMemoryPaginator(
            items: $this->createServiceGroups($rows),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function findNamesByIds(Collection $ids): Collection
    {
        $idValues = array_values(array_map(static fn (ServiceGroupId $id): int => $id->value, $ids->toArray()));
        if ($idValues === []) {
            return new Collection([], ServiceGroupName::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('sg.sg_id', 'sg.sg_name')
            ->from(self::TABLE_NAME, 'sg')
            ->where($qb->expr()->in('sg.sg_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        /** @var list<array{sg_id: int|string, sg_name: string|null}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        // `sg_name` is nullable; a nameless row reads as "not found".
        $names = [];
        foreach ($rows as $row) {
            if (($name = (string) $row['sg_name']) !== '') {
                $names[(int) $row['sg_id']] = new ServiceGroupName($name);
            }
        }

        return new Collection($names, ServiceGroupName::class);
    }

    public function findOne(ServiceGroupId $id, ActingUser $actor): ?ServiceGroup
    {
        if (! $this->accessScopes->serviceGroups($actor)->allows($id)) {
            return null;
        }

        $qb = $this->createNamedGroupsQuery();
        $qb->select(...self::COLUMNS)
            ->andWhere($qb->expr()->eq('sg.sg_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)));

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();
        if ($row === false) {
            return null;
        }

        return $this->transformer->transform([
            ...$row,
            'services' => $this->findRelationRows($id, hostRegister: '1', serviceRegister: '1'),
            'service_templates' => $this->findRelationRows($id, hostRegister: '0', serviceRegister: '0'),
        ]);
    }

    public function isNameUsed(ServiceGroupName $name): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'sg')
            ->where($qb->expr()->eq('sg.sg_name', $qb->createNamedParameter($name->value)))
            ->setMaxResults(1);

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function add(ServiceGroup $serviceGroup): void
    {
        $this->connection->insert(self::TABLE_NAME, [
            'sg_name' => $serviceGroup->name->value,
            'sg_alias' => $serviceGroup->alias?->value,
            'sg_comment' => $serviceGroup->comment?->value,
            'geo_coords' => $serviceGroup->geoCoordinates instanceof GeoCoordinates ? (string) $serviceGroup->geoCoordinates : null,
            'sg_activate' => $serviceGroup->isActivated ? '1' : '0',
        ]);

        $id = (int) $this->connection->lastInsertId();
        if ($id === 0) {
            throw new \RuntimeException(sprintf('Unable to retrieve last insert ID for "%s".', self::TABLE_NAME));
        }
        $this->setId($serviceGroup, new ServiceGroupId($id));

        $rows = [
            ...array_map(
                static fn (HostServicePair $pair): array => [$pair->hostId->value, $pair->serviceId->value],
                array_values($serviceGroup->services->toArray()),
            ),
            ...array_map(
                static fn (ServiceTemplatePair $pair): array => [$pair->hostTemplateId->value, $pair->serviceTemplateId->value],
                array_values($serviceGroup->serviceTemplates->toArray()),
            ),
        ];
        foreach ($rows as [$hostId, $serviceId]) {
            $this->connection->insert('servicegroup_relation', [
                'servicegroup_sg_id' => $id,
                'host_host_id' => $hostId,
                'service_service_id' => $serviceId,
            ]);
        }
    }

    public function findPollerIdsToFlag(ServiceGroupId $id): Collection
    {
        return $this->findPollerIds($id, includeDisabled: false);
    }

    public function isNameUsedByAnotherGroup(ServiceGroupName $name, ServiceGroupId $id): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'sg')
            ->where($qb->expr()->eq('sg.sg_name', $qb->createNamedParameter($name->value)))
            ->andWhere($qb->expr()->neq('sg.sg_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->setMaxResults(1);

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function update(ServiceGroup $serviceGroup): void
    {
        $id = $serviceGroup->id();
        $changedValues = $this->changedValues($id, [
            'sg_name' => $serviceGroup->name->value,
            'sg_alias' => $serviceGroup->alias?->value,
            'sg_comment' => $serviceGroup->comment?->value,
            'geo_coords' => $serviceGroup->geoCoordinates instanceof GeoCoordinates ? (string) $serviceGroup->geoCoordinates : null,
            'sg_activate' => $serviceGroup->isActivated ? '1' : '0',
        ]);
        if ($changedValues !== []) {
            $this->connection->update(self::TABLE_NAME, $changedValues, ['sg_id' => $id->value]);
        }

        $this->syncRelationRows(
            $id,
            $this->findRelationRows($id, hostRegister: '1', serviceRegister: '1'),
            array_map(
                static fn (HostServicePair $pair): array => ['host_id' => $pair->hostId->value, 'service_id' => $pair->serviceId->value],
                array_values($serviceGroup->services->toArray()),
            ),
        );
        $this->syncRelationRows(
            $id,
            $this->findRelationRows($id, hostRegister: '0', serviceRegister: '0'),
            array_map(
                static fn (ServiceTemplatePair $pair): array => ['host_id' => $pair->hostTemplateId->value, 'service_id' => $pair->serviceTemplateId->value],
                array_values($serviceGroup->serviceTemplates->toArray()),
            ),
        );
    }

    public function findPollerIdsToFlagIncludingDisabled(ServiceGroupId $id): Collection
    {
        return $this->findPollerIds($id, includeDisabled: true);
    }

    public function remove(ServiceGroup $serviceGroup): void
    {
        $id = $serviceGroup->id()->value;
        $parentDependencyIds = $this->findDependencyIds('dependency_servicegroupParent_relation', 'servicegroup_sg_id', $id);

        $qb = $this->connection->createQueryBuilder();
        $qb->delete(self::TABLE_NAME)
            ->where($qb->expr()->eq('sg_id', $qb->createNamedParameter($id, ParameterType::INTEGER)))
            ->executeStatement();

        $this->deleteDependenciesWithoutMember('dependency_servicegroupParent_relation', $parentDependencyIds);
    }

    /**
     * @return Collection<PollerId>
     */
    private function findPollerIds(ServiceGroupId $id, bool $includeDisabled): Collection
    {
        // UNION dedupes, so a template loop cannot recurse forever. A disabled template stops the descent.
        $sql = <<<'SQL'
            WITH RECURSIVE group_rows AS (
                SELECT sgr.host_host_id, sgr.hostgroup_hg_id, s.service_id, s.service_register
                FROM servicegroup_relation sgr
                INNER JOIN servicegroup sg ON sg.sg_id = sgr.servicegroup_sg_id AND (sg.sg_activate = '1' OR :includeDisabled = 1)
                INNER JOIN service s ON s.service_id = sgr.service_service_id AND s.service_activate = '1'
                WHERE sgr.servicegroup_sg_id = :id
            ),
            inheritors (id, register) AS (
                SELECT s.service_id, s.service_register
                FROM service s
                INNER JOIN group_rows gr ON gr.service_id = s.service_template_model_stm_id AND gr.service_register = '0'
                WHERE s.service_activate = '1'
                UNION
                SELECT s.service_id, s.service_register
                FROM service s
                INNER JOIN inheritors i ON i.id = s.service_template_model_stm_id AND i.register = '0'
                WHERE s.service_activate = '1'
            ),
            group_hosts (id) AS (
                SELECT gr.host_host_id
                FROM group_rows gr
                WHERE gr.service_register != '0' AND gr.hostgroup_hg_id IS NULL
                UNION
                SELECT hgr.host_host_id
                FROM group_rows gr
                INNER JOIN hostgroup hg ON hg.hg_id = gr.hostgroup_hg_id AND hg.hg_activate = '1'
                INNER JOIN hostgroup_relation hgr ON hgr.hostgroup_hg_id = hg.hg_id
                WHERE gr.service_register != '0'
                UNION
                SELECT hsr.host_host_id
                FROM inheritors i
                INNER JOIN host_service_relation hsr ON hsr.service_service_id = i.id
                WHERE i.register != '0' AND hsr.hostgroup_hg_id IS NULL
                UNION
                SELECT hgr.host_host_id
                FROM inheritors i
                INNER JOIN host_service_relation hsr ON hsr.service_service_id = i.id
                INNER JOIN hostgroup hg ON hg.hg_id = hsr.hostgroup_hg_id AND hg.hg_activate = '1'
                INNER JOIN hostgroup_relation hgr ON hgr.hostgroup_hg_id = hg.hg_id
                WHERE i.register != '0'
            )
            SELECT DISTINCT nhr.nagios_server_id
            FROM group_hosts gh
            INNER JOIN host h ON h.host_id = gh.id AND h.host_activate = '1'
            INNER JOIN ns_host_relation nhr ON nhr.host_host_id = h.host_id
            ORDER BY nhr.nagios_server_id
            SQL;

        /** @var list<int|string> $pollerIds */
        $pollerIds = $this->connection->executeQuery(
            $sql,
            ['id' => $id->value, 'includeDisabled' => (int) $includeDisabled],
            ['id' => ParameterType::INTEGER, 'includeDisabled' => ParameterType::INTEGER],
        )->fetchFirstColumn();

        return new Collection(
            array_map(static fn (int|string $pollerId): PollerId => new PollerId((int) $pollerId), $pollerIds),
            PollerId::class,
        );
    }

    private function createNamedGroupsQuery(): QueryBuilder
    {
        // sg_name is nullable while ServiceGroupName requires a non-empty value: such a row is not a group the API
        // can return, and must not fail a whole listing.
        return $this->connection->createQueryBuilder()
            ->from(self::TABLE_NAME, 'sg')
            ->where("sg.sg_name IS NOT NULL AND sg.sg_name != ''");
    }

    /**
     * The group's rows linking a host and a service of the given registration types, without host group, once per
     * pair, ordered by host then service id.
     *
     * @param '0'|'1' $hostRegister
     * @param '0'|'1' $serviceRegister
     *
     * @return list<array{host_id: int, service_id: int}>
     */
    private function findRelationRows(ServiceGroupId $id, string $hostRegister, string $serviceRegister): array
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('DISTINCT h.host_id', 's.service_id')
            ->from('servicegroup_relation', 'sgr')
            ->innerJoin('sgr', 'host', 'h', 'h.host_id = sgr.host_host_id AND h.host_register = ' . $qb->createNamedParameter($hostRegister))
            ->innerJoin('sgr', 'service', 's', 's.service_id = sgr.service_service_id AND s.service_register = ' . $qb->createNamedParameter($serviceRegister))
            ->where($qb->expr()->eq('sgr.servicegroup_sg_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->andWhere('sgr.hostgroup_hg_id IS NULL')
            ->orderBy('h.host_id')
            ->addOrderBy('s.service_id');

        /** @var list<array{host_id: int|string, service_id: int|string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return array_map(
            static fn (array $row): array => ['host_id' => (int) $row['host_id'], 'service_id' => (int) $row['service_id']],
            $rows,
        );
    }

    /**
     * The values that differ from the stored ones; an empty and an unset value are the same, so a stored empty value
     * stays as stored.
     *
     * @param array<string, ?string> $values by column
     *
     * @return array<string, ?string>
     */
    private function changedValues(ServiceGroupId $id, array $values): array
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select(...array_keys($values))
            ->from(self::TABLE_NAME)
            ->where($qb->expr()->eq('sg_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)));

        /** @var array<string, int|string|null>|false $stored */
        $stored = $qb->executeQuery()->fetchAssociative();
        if ($stored === false) {
            return $values;
        }

        return array_filter(
            $values,
            static fn (?string $value, string $column): bool => ($value ?? '') !== (string) ($stored[$column] ?? ''),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Deletes every copy of a stored row the group no longer has, and inserts the rows it gained.
     *
     * @param list<array{host_id: int, service_id: int}> $storedRows
     * @param list<array{host_id: int, service_id: int}> $rows
     */
    private function syncRelationRows(ServiceGroupId $id, array $storedRows, array $rows): void
    {
        foreach (array_diff_key($this->keyedRows($storedRows), $this->keyedRows($rows)) as $row) {
            $qb = $this->connection->createQueryBuilder();
            $qb->delete('servicegroup_relation')
                ->where($qb->expr()->eq('servicegroup_sg_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
                ->andWhere($qb->expr()->eq('host_host_id', $qb->createNamedParameter($row['host_id'], ParameterType::INTEGER)))
                ->andWhere($qb->expr()->eq('service_service_id', $qb->createNamedParameter($row['service_id'], ParameterType::INTEGER)))
                ->andWhere($qb->expr()->isNull('hostgroup_hg_id'))
                ->executeStatement();
        }

        foreach (array_diff_key($this->keyedRows($rows), $this->keyedRows($storedRows)) as $row) {
            $this->connection->insert('servicegroup_relation', [
                'servicegroup_sg_id' => $id->value,
                'host_host_id' => $row['host_id'],
                'service_service_id' => $row['service_id'],
            ]);
        }
    }

    /**
     * @param list<array{host_id: int, service_id: int}> $rows
     *
     * @return array<string, array{host_id: int, service_id: int}>
     */
    private function keyedRows(array $rows): array
    {
        $keyed = [];
        foreach ($rows as $row) {
            $keyed[$row['host_id'] . '-' . $row['service_id']] = $row;
        }

        return $keyed;
    }

    /**
     * A LIKE pattern matching values that contain $value, its wildcards and escape character taken literally.
     */
    private function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }

    /**
     * @param array<RowTypeAlias> $rows
     *
     * @return Collection<ServiceGroup>
     */
    private function createServiceGroups(array $rows): Collection
    {
        return new Collection(
            array_map(
                fn (array $row): ServiceGroup => $this->transformer->transform($row),
                $rows
            ),
            ServiceGroup::class
        );
    }
}
