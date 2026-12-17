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

namespace App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Resource\MonitoredGroup;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
use App\Monitoring\Domain\Repository\MonitoredGroupRepository;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Aggregate\AggregateRootId;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the host groups, service groups and pollers the broker stores in the real-time database. Two scopes apply:
 * the groups or pollers the actor's ACL resources grant, then the ACL cache (`centreon_acl`) for the resources they
 * must hold, checked in the same query.
 *
 * @phpstan-type GroupRowTypeAlias = array{id: int|string, name: string}
 */
final readonly class DbalMonitoredGroupRepository implements MonitoredGroupRepository
{
    use DbalCriteriaApplierTrait;
    use RealTimeQueryTrait;

    /**
     * @param TransformerInterface<GroupRowTypeAlias, MonitoredGroup> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $connection,
        private AccessScopeResolver $accessScopes,
        #[Autowire(service: MonitoredGroupTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function findHostGroups(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable
    {
        $groupScope = $criteria->accessScope($this->accessScopes->hostGroups(...), HostGroupId::class);
        $aclScope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...), AccessGroupId::class);
        if ($groupScope->allowsNothing() || $aclScope->allowsNothing()) {
            return $this->emptyResult($criteria, MonitoredGroup::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('hg.hostgroup_id AS id', 'hg.name')
            ->from('hostgroups', 'hg')
            ->where(sprintf(
                'EXISTS (
                    SELECT 1 FROM hosts_hostgroups hhg
                    INNER JOIN hosts h ON h.host_id = hhg.host_id AND h.enabled = 1
                    INNER JOIN instances i ON i.instance_id = h.instance_id AND i.deleted = 0
                    WHERE hhg.hostgroup_id = hg.hostgroup_id AND h.name NOT LIKE %s%s
                )',
                $qb->createNamedParameter($this->startingWith(MonitoredResource::MODULE_HOSTS_PREFIX)),
                $this->aclCondition($qb, $aclScope, 'acl.service_id IS NULL'),
            ));
        $this->restrictToGroups($qb, 'hg.hostgroup_id', $groupScope);

        return $this->listGroups($qb, $criteria, 'hg');
    }

    public function findServiceGroups(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable
    {
        $groupScope = $criteria->accessScope($this->accessScopes->serviceGroups(...), ServiceGroupId::class);
        $aclScope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...), AccessGroupId::class);
        if ($groupScope->allowsNothing() || $aclScope->allowsNothing()) {
            return $this->emptyResult($criteria, MonitoredGroup::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('sg.servicegroup_id AS id', 'sg.name')
            ->from('servicegroups', 'sg')
            ->where(sprintf(
                'EXISTS (
                    SELECT 1 FROM services_servicegroups ssg
                    INNER JOIN services s ON s.host_id = ssg.host_id AND s.service_id = ssg.service_id AND s.enabled = 1
                    INNER JOIN hosts h ON h.host_id = s.host_id AND h.enabled = 1
                    INNER JOIN instances i ON i.instance_id = h.instance_id AND i.deleted = 0
                    WHERE ssg.servicegroup_id = sg.servicegroup_id%s
                )',
                $this->aclCondition($qb, $aclScope, 'acl.service_id = s.service_id'),
            ));
        $this->restrictToGroups($qb, 'sg.servicegroup_id', $groupScope);

        return $this->listGroups($qb, $criteria, 'sg');
    }

    public function findPollers(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable
    {
        $pollerScope = $criteria->accessScope($this->accessScopes->pollers(...), PollerId::class);
        $aclScope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...), AccessGroupId::class);
        if ($pollerScope->allowsNothing() || $aclScope->allowsNothing()) {
            return $this->emptyResult($criteria, MonitoredGroup::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('i.instance_id AS id', 'i.name')
            ->from('instances', 'i')
            ->where('i.deleted = 0')
            ->andWhere(sprintf(
                'EXISTS (
                    SELECT 1 FROM hosts h
                    WHERE h.instance_id = i.instance_id AND h.enabled = 1 AND h.name NOT LIKE %s%s
                )',
                $qb->createNamedParameter($this->startingWith(MonitoredResource::MODULE_HOSTS_PREFIX)),
                $this->aclCondition($qb, $aclScope, 'acl.service_id IS NULL'),
            ));
        $this->restrictToGroups($qb, 'i.instance_id', $pollerScope);

        return $this->listGroups($qb, $criteria, 'i');
    }

    /**
     * The condition, added to a subquery on `h`, that one of the scope's Access Groups is granted the host, or one
     * of its services, in the ACL cache. Empty for an unrestricted scope.
     *
     * @param AccessScope<AccessGroupId> $scope
     * @param string $serviceCondition how an ACL row is matched to the service, or to none for a host
     */
    private function aclCondition(QueryBuilder $qb, AccessScope $scope, string $serviceCondition): string
    {
        if ($scope->isUnrestricted()) {
            return '';
        }

        return sprintf(
            ' AND EXISTS (SELECT 1 FROM centreon_acl acl WHERE acl.host_id = h.host_id AND %s AND acl.group_id IN (%s))',
            $serviceCondition,
            $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER),
        );
    }

    /**
     * @template T of AggregateRootId
     *
     * @param AccessScope<T> $scope
     */
    private function restrictToGroups(QueryBuilder $qb, string $idColumn, AccessScope $scope): void
    {
        if (! $scope->isUnrestricted()) {
            $qb->andWhere($qb->expr()->in($idColumn, $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER)));
        }
    }

    /**
     * @param string $alias the alias of the table listed, whose `name` filters and sorts
     *
     * @return \IteratorAggregate<int, MonitoredGroup>&\Countable
     */
    private function listGroups(QueryBuilder $qb, MonitoredResourceCriteria $criteria, string $alias): \IteratorAggregate&\Countable
    {
        if (($name = $criteria->getName()) !== null) {
            $qb->andWhere($qb->expr()->like("{$alias}.name", $qb->createNamedParameter($this->containing($name))));
        }

        $direction = ($criteria->getSort()['name'] ?? SortDirectionEnum::ASC) === SortDirectionEnum::DESC ? 'DESC' : 'ASC';
        $qb->orderBy("{$alias}.name", $direction)
            ->addOrderBy('id', 'ASC');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            return $this->fetchGroups($qb);
        }

        $this->applyPagination($qb, $pagination);
        $count = $this->countMatching($qb, 'COUNT(*)');

        return new InMemoryPaginator(
            items: $this->fetchGroups($qb),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    /**
     * @return Collection<MonitoredGroup>
     */
    private function fetchGroups(QueryBuilder $qb): Collection
    {
        /** @var list<GroupRowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(array_map(fn (array $row): MonitoredGroup => $this->transformer->transform($row), $rows), MonitoredGroup::class);
    }
}
