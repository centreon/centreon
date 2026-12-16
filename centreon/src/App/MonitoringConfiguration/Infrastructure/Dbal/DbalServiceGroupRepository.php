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

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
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
