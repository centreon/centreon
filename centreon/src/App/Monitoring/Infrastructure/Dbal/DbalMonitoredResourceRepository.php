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

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
use App\Monitoring\Domain\Repository\MonitoredResourceRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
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
 * Reads the hosts and services the broker stores in the real-time database, where the ACL cache (`centreon_acl`)
 * lives too: the access scope is applied in the same query. Whatever the number of resources asked, a lookup runs
 * at most two queries: one for the hosts, one for the services.
 *
 * @phpstan-type HostRowTypeAlias = array{host_id: int|string, name: string, instance_id: int|string}
 * @phpstan-type ServiceRowTypeAlias = array{
 *   host_id: int|string,
 *   service_id: int|string,
 *   description: string,
 *   display_name: string|null,
 *   host_name: string,
 *   instance_id: int|string,
 * }
 */
final readonly class DbalMonitoredResourceRepository implements MonitoredResourceRepository
{
    use DbalCriteriaApplierTrait;

    /** The module hosts, `_` taken literally. */
    private const MODULE_HOSTS_PATTERN = '\_Module\_%';

    /**
     * @param TransformerInterface<HostRowTypeAlias, MonitoredResource> $hostTransformer
     * @param TransformerInterface<ServiceRowTypeAlias, MonitoredResource> $serviceTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $connection,
        private AccessScopeResolver $accessScopes,
        #[Autowire(service: MonitoredHostTransformer::class)]
        private TransformerInterface $hostTransformer,
        #[Autowire(service: MonitoredServiceTransformer::class)]
        private TransformerInterface $serviceTransformer,
    ) {
    }

    public function findAccessible(Collection $ids, ActingUser $actor): Collection
    {
        $resources = new Collection([], MonitoredResource::class);
        $scope = $this->accessScopes->serviceAccessGroups($actor);
        if (count($ids) === 0 || $scope->allowsNothing()) {
            return $resources;
        }

        $hostIds = [];
        $servicePairs = [];
        foreach ($ids as $id) {
            if ($id->isHost()) {
                $hostIds[$id->hostId] = $id->hostId;
            } else {
                $servicePairs[$id->hostId . ':' . $id->serviceId] = $id;
            }
        }

        if ($hostIds !== []) {
            $qb = $this->createHostsQuery($scope);
            $qb->andWhere($qb->expr()->in('h.host_id', $qb->createNamedParameter(array_values($hostIds), ArrayParameterType::INTEGER)));
            foreach ($this->fetchHosts($qb) as $host) {
                $resources->add($host);
            }
        }

        if ($servicePairs !== []) {
            foreach ($this->findServicePairs($servicePairs, $scope) as $service) {
                $resources->add($service);
            }
        }

        return $resources;
    }

    public function findHosts(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable
    {
        $scope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...), AccessGroupId::class);
        if ($scope->allowsNothing()) {
            return $this->emptyResult($criteria, MonitoredResource::class);
        }

        $qb = $this->createHostsQuery($scope);
        // The module hosts (`_Module_*`), which carry meta services, business activities and the like, are left out.
        $qb->andWhere($qb->expr()->notLike('h.name', $qb->createNamedParameter(self::MODULE_HOSTS_PATTERN)));
        if (($name = $criteria->getName()) !== null) {
            $qb->andWhere($qb->expr()->like('h.name', $qb->createNamedParameter($this->containing($name))));
        }

        $qb->orderBy('h.name', $this->nameDirection($criteria))
            ->addOrderBy('h.host_id', 'ASC');

        return $this->paginate($qb, $criteria, $this->fetchHosts(...));
    }

    public function findServices(MonitoredResourceCriteria $criteria): \IteratorAggregate&\Countable
    {
        $scope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...), AccessGroupId::class);
        if ($scope->allowsNothing()) {
            return $this->emptyResult($criteria, MonitoredResource::class);
        }

        $qb = $this->createServicesQuery($scope);
        if (($name = $criteria->getName()) !== null) {
            $pattern = $qb->createNamedParameter($this->containing($name));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('h.name', $pattern),
                $qb->expr()->like('s.display_name', $pattern),
            ));
        }

        $direction = $this->nameDirection($criteria);
        $qb->orderBy('h.name', $direction)
            ->addOrderBy('s.display_name', $direction)
            ->addOrderBy('s.host_id', 'ASC')
            ->addOrderBy('s.service_id', 'ASC');

        return $this->paginate($qb, $criteria, $this->fetchServices(...));
    }

    /**
     * The enabled hosts of existing pollers the scope allows. A host is granted by its ACL row without a service.
     *
     * A deleted poller keeps its row, flagged deleted: no engine would receive the commands sent to its hosts,
     * and the comments listing leaves it out too.
     *
     * @param AccessScope<AccessGroupId> $scope
     */
    private function createHostsQuery(AccessScope $scope): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('h.host_id', 'h.name', 'h.instance_id')
            ->from('hosts', 'h')
            ->innerJoin('h', 'instances', 'i', 'i.instance_id = h.instance_id AND i.deleted = 0')
            ->where('h.enabled = 1');
        $this->restrictToScope($qb, $scope, 'acl.service_id IS NULL');

        return $qb;
    }

    /**
     * The enabled services of enabled hosts of existing pollers the scope allows, as for the hosts. A service is
     * granted by its own ACL row.
     *
     * @param AccessScope<AccessGroupId> $scope
     */
    private function createServicesQuery(AccessScope $scope): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('s.host_id', 's.service_id', 's.description', 's.display_name', 'h.name AS host_name', 'h.instance_id')
            ->from('services', 's')
            ->innerJoin('s', 'hosts', 'h', 'h.host_id = s.host_id AND h.enabled = 1')
            ->innerJoin('h', 'instances', 'i', 'i.instance_id = h.instance_id AND i.deleted = 0')
            ->where('s.enabled = 1');
        $this->restrictToScope($qb, $scope, 'acl.service_id = s.service_id');

        return $qb;
    }

    /**
     * The services are looked up among every requested host and service id, then narrowed to the requested
     * pairs: one indexed query, however many pairs.
     *
     * @param non-empty-array<string, MonitoredResourceId> $pairs indexed by "<host id>:<service id>"
     * @param AccessScope<AccessGroupId> $scope
     *
     * @return Collection<MonitoredResource>
     */
    private function findServicePairs(array $pairs, AccessScope $scope): Collection
    {
        $hostIds = array_values(array_unique(array_map(static fn (MonitoredResourceId $id): int => $id->hostId, $pairs)));
        $serviceIds = array_values(array_unique(array_map(static fn (MonitoredResourceId $id): int => (int) $id->serviceId, $pairs)));

        $qb = $this->createServicesQuery($scope);
        $qb->andWhere($qb->expr()->in('s.host_id', $qb->createNamedParameter($hostIds, ArrayParameterType::INTEGER)))
            ->andWhere($qb->expr()->in('s.service_id', $qb->createNamedParameter($serviceIds, ArrayParameterType::INTEGER)));

        return new Collection(
            array_values(array_filter(
                $this->fetchServices($qb)->toArray(),
                static fn (MonitoredResource $service): bool => isset($pairs[$service->id->hostId . ':' . $service->id->serviceId]),
            )),
            MonitoredResource::class,
        );
    }

    /**
     * Keeps the rows of resources one of the scope's Access Groups is granted in the ACL cache.
     *
     * @param AccessScope<AccessGroupId> $scope
     * @param string $serviceCondition how an ACL row is matched to the row's service, or to none for a host
     */
    private function restrictToScope(QueryBuilder $qb, AccessScope $scope, string $serviceCondition): void
    {
        if ($scope->isUnrestricted()) {
            return;
        }

        $qb->andWhere(sprintf(
            'EXISTS (SELECT 1 FROM centreon_acl acl WHERE acl.host_id = h.host_id AND %s AND acl.group_id IN (%s))',
            $serviceCondition,
            $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER),
        ));
    }

    /**
     * @param \Closure(QueryBuilder): Collection<MonitoredResource> $fetch
     *
     * @return \IteratorAggregate<int, MonitoredResource>&\Countable
     */
    private function paginate(QueryBuilder $qb, MonitoredResourceCriteria $criteria, \Closure $fetch): \IteratorAggregate&\Countable
    {
        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            return $fetch($qb);
        }

        $this->applyPagination($qb, $pagination);
        $count = $this->countMatching($qb, 'COUNT(*)');

        return new InMemoryPaginator(
            items: $fetch($qb),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    /**
     * @return 'ASC'|'DESC'
     */
    private function nameDirection(MonitoredResourceCriteria $criteria): string
    {
        return ($criteria->getSort()['name'] ?? SortDirectionEnum::ASC) === SortDirectionEnum::DESC ? 'DESC' : 'ASC';
    }

    /**
     * A LIKE pattern matching values that contain $value, its wildcards and escape character taken literally.
     */
    private function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }

    /**
     * @return Collection<MonitoredResource>
     */
    private function fetchHosts(QueryBuilder $qb): Collection
    {
        /** @var list<HostRowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(array_map(fn (array $row): MonitoredResource => $this->hostTransformer->transform($row), $rows), MonitoredResource::class);
    }

    /**
     * @return Collection<MonitoredResource>
     */
    private function fetchServices(QueryBuilder $qb): Collection
    {
        /** @var list<ServiceRowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(array_map(fn (array $row): MonitoredResource => $this->serviceTransformer->transform($row), $rows), MonitoredResource::class);
    }
}
