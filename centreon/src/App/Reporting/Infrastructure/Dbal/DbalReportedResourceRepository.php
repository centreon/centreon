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

namespace App\Reporting\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Reporting\Domain\Model\Resource\ReportedHost;
use App\Reporting\Domain\Model\Resource\ReportedHostGroup;
use App\Reporting\Domain\Model\Resource\ReportedServiceGroup;
use App\Reporting\Domain\Repository\Criteria\ReportedResourceCriteria;
use App\Reporting\Domain\Repository\ReportedResourceRepository;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * The enabled resources a report may be asked for, by name: the hosts the real-time ACL cache grants, the groups
 * the ACL resources grant.
 */
final readonly class DbalReportedResourceRepository extends DbalRepository implements ReportedResourceRepository
{
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        private ArchiveSql $sql,
        private AccessScopeResolver $accessScopes,
    ) {
    }

    public function findHosts(ReportedResourceCriteria $criteria): Collection|Paginator
    {
        $scope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...));
        if ($scope->allowsNothing()) {
            return $this->nothing($criteria, ReportedHost::class);
        }

        $queryBuilder = $this->connection->createQueryBuilder()
            ->from('host', 'r')
            ->where("r.host_register = '1'")
            ->andWhere("r.host_activate = '1'");
        $this->sql->applyHostAccess($queryBuilder, 'r.host_id', $scope);

        return $this->list(
            $queryBuilder,
            $criteria,
            ['r.host_id AS id', 'r.host_name AS name'],
            'r.host_name',
            static fn (int $id, string $name): ReportedHost => new ReportedHost(new HostId($id), $name),
            ReportedHost::class,
        );
    }

    public function findHostGroups(ReportedResourceCriteria $criteria): Collection|Paginator
    {
        $scope = $criteria->accessScope($this->accessScopes->hostGroups(...));
        $queryBuilder = $this->connection->createQueryBuilder()
            ->from('hostgroup', 'r')
            ->where("r.hg_activate = '1'");
        if (! $this->restrict($queryBuilder, 'r.hg_id', $scope)) {
            return $this->nothing($criteria, ReportedHostGroup::class);
        }

        return $this->list(
            $queryBuilder,
            $criteria,
            ['r.hg_id AS id', 'r.hg_name AS name'],
            'r.hg_name',
            static fn (int $id, string $name): ReportedHostGroup => new ReportedHostGroup(new HostGroupId($id), $name),
            ReportedHostGroup::class,
        );
    }

    public function findServiceGroups(ReportedResourceCriteria $criteria): Collection|Paginator
    {
        $scope = $criteria->accessScope($this->accessScopes->serviceGroups(...));
        $queryBuilder = $this->connection->createQueryBuilder()
            ->from('servicegroup', 'r')
            ->where("r.sg_activate = '1'");
        if (! $this->restrict($queryBuilder, 'r.sg_id', $scope)) {
            return $this->nothing($criteria, ReportedServiceGroup::class);
        }

        return $this->list(
            $queryBuilder,
            $criteria,
            ['r.sg_id AS id', 'r.sg_name AS name'],
            'r.sg_name',
            static fn (int $id, string $name): ReportedServiceGroup => new ReportedServiceGroup(new ServiceGroupId($id), $name),
            ReportedServiceGroup::class,
        );
    }

    /**
     * Keeps the ids of the scope.
     *
     * @param AccessScope<HostGroupId>|AccessScope<ServiceGroupId> $scope
     *
     * @return bool false when the scope allows nothing
     */
    private function restrict(QueryBuilder $queryBuilder, string $idColumn, AccessScope $scope): bool
    {
        if ($scope->isUnrestricted()) {
            return true;
        }
        if ($scope->allowsNothing()) {
            return false;
        }

        $queryBuilder
            ->andWhere("{$idColumn} IN (:allowedIds)")
            ->setParameter('allowedIds', $scope->allowedIdValues(), ArrayParameterType::INTEGER);

        return true;
    }

    /**
     * @template T of object
     *
     * @param list<string> $select the id as `id`, the name as `name`
     * @param \Closure(int, string): T $build
     * @param class-string<T> $className
     *
     * @return Collection<T>|Paginator<T>
     */
    private function list(
        QueryBuilder $queryBuilder,
        ReportedResourceCriteria $criteria,
        array $select,
        string $nameColumn,
        \Closure $build,
        string $className,
    ): Collection|Paginator {
        $name = $criteria->getName();
        if ($name !== null) {
            $queryBuilder->andWhere("{$nameColumn} LIKE :name")->setParameter('name', ArchiveSql::contains($name));
        }
        $counting = clone $queryBuilder;

        $queryBuilder->select(...$select)->orderBy($nameColumn)->addOrderBy('id');
        $pagination = $criteria->getPagination();
        if ($pagination instanceof Pagination) {
            $queryBuilder->setFirstResult($pagination->getOffset())->setMaxResults($pagination->itemsPerPage);
        }

        $resources = [];
        foreach ($queryBuilder->executeQuery()->fetchAllAssociative() as $row) {
            Assert::numeric($row['id']);
            Assert::string($row['name']);
            $resources[] = $build((int) $row['id'], $row['name']);
        }
        $items = new Collection($resources, $className);
        if (! $pagination instanceof Pagination) {
            return $items;
        }

        $count = $counting->select('COUNT(*)')->executeQuery()->fetchOne();
        Assert::numeric($count);

        return new InMemoryPaginator($items, (int) $count, $pagination->page, $pagination->itemsPerPage);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $className
     *
     * @return Collection<T>|Paginator<T>
     */
    private function nothing(ReportedResourceCriteria $criteria, string $className): Collection|Paginator
    {
        $pagination = $criteria->getPagination();

        return $pagination instanceof Pagination
            ? new InMemoryPaginator(new Collection([], $className), 0, $pagination->page, $pagination->itemsPerPage)
            : new Collection([], $className);
    }
}
