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

namespace App\Performance\Infrastructure\Dbal;

use App\Performance\Domain\Model\GraphHost;
use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Model\GraphService;
use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use App\Performance\Domain\Repository\MetricCatalogRepository;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Aggregate\AggregateRootId;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Reads the graphed hosts, services and metrics from the real-time storage, where the metrics, the services
 * they belong to and the ACL cache live together.
 *
 * Every query is restricted to the host and service pairs of the acting user's Access Groups in the ACL cache,
 * on the host AND the service: a service attached through a host group shares its service id with the other
 * hosts of the group, so the service id alone would leak them. A user with no Access Group sees nothing.
 */
final readonly class DbalMetricCatalogRepository implements MetricCatalogRepository
{
    use DbalCriteriaApplierTrait;
    private const HOST_GROUP_TAG_TYPE = 1;
    private const SERVICE_GROUP_TAG_TYPE = 0;
    private const HOST_RESOURCE_TYPE = 1;
    private const SERVICE_RESOURCE_TYPE = 0;

    /** The host meta services are attached to. */
    private const META_HOST = '_Module_Meta';

    /**
     * The name a service is shown by: its description, but a meta service's is "meta_<id>", so it goes by the name
     * given to it, kept as the display name of its real-time service.
     */
    private const SERVICE_NAME = "CASE WHEN i.host_name = '" . self::META_HOST . "'
        THEN COALESCE(NULLIF(s.display_name, ''), i.service_description)
        ELSE i.service_description END";

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $connection,
        private AccessScopeResolver $accessScopes,
    ) {
    }

    public function findHosts(MetricCatalogCriteria $criteria): \IteratorAggregate&\Countable
    {
        if (! ($qb = $this->scopedQuery($criteria)) instanceof QueryBuilder) {
            return $this->emptyResult($criteria, GraphHost::class);
        }

        $qb->select('i.host_id', 'MIN(i.host_name) AS host_name')
            ->groupBy('i.host_id')
            ->orderBy('host_name')
            ->addOrderBy('i.host_id');

        return $this->fetch(
            $qb,
            $criteria,
            'COUNT(DISTINCT i.host_id)',
            fn (array $row): GraphHost => new GraphHost(
                id: $this->intColumn($row, 'host_id'),
                name: $this->stringColumn($row, 'host_name'),
            ),
            GraphHost::class,
        );
    }

    public function findServices(MetricCatalogCriteria $criteria): \IteratorAggregate&\Countable
    {
        if (! ($qb = $this->scopedQuery($criteria)) instanceof QueryBuilder) {
            return $this->emptyResult($criteria, GraphService::class);
        }

        $qb->select('i.id AS index_id', 'i.host_id', 'i.host_name', 'i.service_id', self::SERVICE_NAME . ' AS service_name')
            ->groupBy('i.id')
            ->orderBy('i.host_name')
            ->addOrderBy('service_name')
            ->addOrderBy('i.id');

        return $this->fetch(
            $qb,
            $criteria,
            'COUNT(DISTINCT i.id)',
            fn (array $row): GraphService => $this->createService($row),
            GraphService::class,
        );
    }

    public function findMetrics(MetricCatalogCriteria $criteria): \IteratorAggregate&\Countable
    {
        if (! ($qb = $this->scopedQuery($criteria)) instanceof QueryBuilder) {
            return $this->emptyResult($criteria, GraphMetric::class);
        }

        $qb->select(
            'm.metric_id',
            'm.metric_name',
            'm.unit_name',
            'i.id AS index_id',
            'i.host_id',
            'i.host_name',
            'i.service_id',
            self::SERVICE_NAME . ' AS service_name',
        )
            ->orderBy('i.host_name')
            ->addOrderBy('service_name')
            ->addOrderBy('m.metric_name')
            ->addOrderBy('m.metric_id');

        return $this->fetch(
            $qb,
            $criteria,
            'COUNT(m.metric_id)',
            fn (array $row): GraphMetric => new GraphMetric(
                id: $this->intColumn($row, 'metric_id'),
                name: $this->stringColumn($row, 'metric_name'),
                unit: is_string($row['unit_name'] ?? null) ? $row['unit_name'] : '',
                service: $this->createService($row),
            ),
            GraphMetric::class,
        );
    }

    /**
     * The visible metrics joined to their service, restricted to the actor's scope and to the criteria's filters,
     * or null when the actor may see nothing at all.
     */
    private function scopedQuery(MetricCatalogCriteria $criteria): ?QueryBuilder
    {
        $scope = $this->accessScopes->serviceAccessGroups($criteria->actor);
        if (! $scope->isUnrestricted() && $scope->allowsNothing()) {
            return null;
        }

        // A group the actor may not see filters on nothing: it must not tell which visible resources belong to it.
        $hostGroupIds = $criteria->getHostGroupIds() === []
            ? null
            : $this->visibleGroupIds($criteria->getHostGroupIds(), $this->accessScopes->hostGroups($criteria->actor));
        $serviceGroupIds = $criteria->getServiceGroupIds() === []
            ? null
            : $this->visibleGroupIds($criteria->getServiceGroupIds(), $this->accessScopes->serviceGroups($criteria->actor));
        if ($hostGroupIds === [] || $serviceGroupIds === []) {
            return null;
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->from('index_data', 'i')
            ->innerJoin('i', 'metrics', 'm', 'm.index_id = i.id')
            // one row at most (unique host_id, service_id): the name of a meta service
            ->leftJoin('i', 'services', 's', 's.host_id = i.host_id AND s.service_id = i.service_id')
            ->where('i.to_delete = 0')
            ->andWhere("i.hidden = '0'")
            ->andWhere('m.to_delete = 0')
            ->andWhere("m.hidden = '0'")
            ->andWhere('i.host_id IS NOT NULL AND i.service_id IS NOT NULL')
            // A nameless row is not a valid state: it only guards against the nullable schema columns.
            ->andWhere("i.host_name IS NOT NULL AND i.host_name != ''")
            ->andWhere("i.service_description IS NOT NULL AND i.service_description != ''")
            ->andWhere("m.metric_name IS NOT NULL AND m.metric_name != ''")
            // Meta services are granted in centreon_acl like any service; the other module resources (_Module_BAM_*,
            // …) are not graphs a user picks.
            ->andWhere(sprintf(
                '(i.host_name NOT LIKE %s OR i.host_name = %s)',
                $qb->createNamedParameter('\_Module\_%'),
                $qb->createNamedParameter(self::META_HOST),
            ));

        if (! $scope->isUnrestricted()) {
            $qb->andWhere(sprintf(
                'EXISTS (
                    SELECT 1 FROM centreon_acl acl
                    WHERE acl.group_id IN (%s) AND acl.host_id = i.host_id AND acl.service_id = i.service_id
                )',
                $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER),
            ));
        }

        $this->filter($qb, $criteria, $hostGroupIds, $serviceGroupIds);

        return $qb;
    }

    /**
     * The requested group ids the actor may see, possibly none.
     *
     * @template T of AggregateRootId
     *
     * @param non-empty-list<int> $requested
     * @param AccessScope<T> $scope
     *
     * @return list<int>
     */
    private function visibleGroupIds(array $requested, AccessScope $scope): array
    {
        if ($scope->isUnrestricted()) {
            return $requested;
        }

        return array_values(array_intersect($requested, $scope->allowedIdValues()));
    }

    /**
     * @param list<int>|null $hostGroupIds
     * @param list<int>|null $serviceGroupIds
     */
    private function filter(QueryBuilder $qb, MetricCatalogCriteria $criteria, ?array $hostGroupIds, ?array $serviceGroupIds): void
    {
        if (($hostIds = $criteria->getHostIds()) !== []) {
            $qb->andWhere($qb->expr()->in('i.host_id', $qb->createNamedParameter($hostIds, ArrayParameterType::INTEGER)));
        }
        if (($serviceIds = $criteria->getServiceIds()) !== []) {
            $qb->andWhere($qb->expr()->in('i.id', $qb->createNamedParameter($serviceIds, ArrayParameterType::INTEGER)));
        }
        if (($metricIds = $criteria->getMetricIds()) !== []) {
            $qb->andWhere($qb->expr()->in('m.metric_id', $qb->createNamedParameter($metricIds, ArrayParameterType::INTEGER)));
        }
        if (($hostName = $criteria->getHostName()) !== null) {
            $qb->andWhere($qb->expr()->like('i.host_name', $qb->createNamedParameter($this->contains($hostName))));
        }
        if (($serviceName = $criteria->getServiceName()) !== null) {
            $qb->andWhere($qb->expr()->like(self::SERVICE_NAME, $qb->createNamedParameter($this->contains($serviceName))));
        }
        if (($resourceNames = $criteria->getResourceNames()) !== []) {
            $qb->andWhere($this->resourceNameCondition($qb, $resourceNames));
        }
        if (($metricName = $criteria->getMetricName()) !== null) {
            // metric_name has a binary collation: compare case-insensitively, as the other names are.
            $qb->andWhere($qb->expr()->like(
                'm.metric_name COLLATE utf8_general_ci',
                $qb->createNamedParameter($this->contains($metricName)),
            ));
        }
        if ($hostGroupIds !== null) {
            $qb->andWhere(sprintf(
                'EXISTS (
                    SELECT 1 FROM resources hr
                    INNER JOIN resources_tags hrt ON hrt.resource_id = hr.resource_id
                    INNER JOIN tags hgt ON hgt.tag_id = hrt.tag_id
                    WHERE hr.type = %d AND hr.id = i.host_id AND hgt.type = %d AND hgt.id IN (%s)
                )',
                self::HOST_RESOURCE_TYPE,
                self::HOST_GROUP_TAG_TYPE,
                $qb->createNamedParameter($hostGroupIds, ArrayParameterType::INTEGER),
            ));
        }
        if ($serviceGroupIds !== null) {
            $qb->andWhere(sprintf(
                'EXISTS (
                    SELECT 1 FROM resources sr
                    INNER JOIN resources_tags srt ON srt.resource_id = sr.resource_id
                    INNER JOIN tags sgt ON sgt.tag_id = srt.tag_id
                    WHERE sr.type = %d AND sr.id = i.service_id AND sr.parent_id = i.host_id
                        AND sgt.type = %d AND sgt.id IN (%s)
                )',
                self::SERVICE_RESOURCE_TYPE,
                self::SERVICE_GROUP_TAG_TYPE,
                $qb->createNamedParameter($serviceGroupIds, ArrayParameterType::INTEGER),
            ));
        }
    }

    /**
     * Hosts named exactly, with every service of them, or host and service pairs named exactly. A meta service
     * answers to its name and to its description (meta_<id>).
     *
     * @param non-empty-list<array{string, string|null}> $resourceNames
     */
    private function resourceNameCondition(QueryBuilder $qb, array $resourceNames): string
    {
        $conditions = [];
        foreach ($resourceNames as [$hostName, $serviceName]) {
            $host = $qb->createNamedParameter($hostName);
            if ($serviceName === null) {
                $conditions[] = "i.host_name = {$host}";

                continue;
            }
            $service = $qb->createNamedParameter($serviceName);
            $conditions[] = "(i.host_name = {$host} AND (i.service_description = {$service} OR "
                . self::SERVICE_NAME . " = {$service}))";
        }

        return '(' . implode(' OR ', $conditions) . ')';
    }

    /**
     * A LIKE pattern matching the value anywhere, the value's own wildcards taken literally.
     */
    private function contains(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }

    /**
     * @param array<string, mixed> $row
     */
    private function createService(array $row): GraphService
    {
        return new GraphService(
            id: $this->intColumn($row, 'index_id'),
            hostId: $this->intColumn($row, 'host_id'),
            hostName: $this->stringColumn($row, 'host_name'),
            serviceId: $this->intColumn($row, 'service_id'),
            name: $this->stringColumn($row, 'service_name'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function intColumn(array $row, string $column): int
    {
        Assert::numeric($row[$column] ?? null, sprintf('Column "%s" must be numeric.', $column));

        return (int) $row[$column];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function stringColumn(array $row, string $column): string
    {
        Assert::string($row[$column] ?? null, sprintf('Column "%s" must be a string.', $column));

        return $row[$column];
    }

    /**
     * @template T of object
     *
     * @param \Closure(array<string, mixed>): T $create
     * @param class-string<T> $itemClass
     *
     * @return Collection<T>|InMemoryPaginator<T>
     */
    private function fetch(
        QueryBuilder $qb,
        MetricCatalogCriteria $criteria,
        string $countExpression,
        \Closure $create,
        string $itemClass,
    ): Collection|InMemoryPaginator {
        $pagination = $criteria->getPagination();
        $count = 0;
        if ($pagination instanceof Pagination) {
            // the total across all pages: countMatching clones the query and strips its sort, grouping and paging
            $count = $this->countMatching($qb, $countExpression);
            $this->applyPagination($qb, $pagination);
        }

        $items = new Collection(
            array_map($create, $qb->executeQuery()->fetchAllAssociative()),
            $itemClass,
        );

        if (! $pagination instanceof Pagination) {
            return $items;
        }

        return new InMemoryPaginator(
            items: $items,
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }
}
