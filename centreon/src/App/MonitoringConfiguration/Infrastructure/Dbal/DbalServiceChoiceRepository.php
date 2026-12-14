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

use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceChoiceRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * @phpstan-type RowTypeAlias = array{
 *   host_id: int|string,
 *   host_name: string,
 *   service_id: int|string,
 *   service_description: string,
 * }
 */
final readonly class DbalServiceChoiceRepository extends DbalRepository implements ServiceChoiceRepository
{
    use DbalCriteriaApplierTrait;

    /**
     * @param TransformerInterface<RowTypeAlias, ServiceChoice> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,

        #[Autowire(service: ServiceChoiceTransformer::class)]
        private TransformerInterface $transformer,

        private AccessScopeResolver $accessScopes,

        #[Autowire(env: 'dbcstg')]
        private string $realTimeDatabaseName,
    ) {
        Assert::stringNotEmpty($realTimeDatabaseName);
    }

    public function findAll(ServiceChoiceCriteria $criteria): \IteratorAggregate&\Countable
    {
        $qb = $this->matching($criteria);
        if (! $qb instanceof QueryBuilder) {
            // Nothing granted, or an empty set of ids, gives an empty result that keeps the paginator envelope.
            return $this->emptyResult($criteria, ServiceChoice::class);
        }

        $qb->select('h.host_id', 'h.host_name', 's.service_id', 's.service_description')
            // The id makes the page order deterministic between two equal names.
            ->orderBy('h.host_name')
            ->addOrderBy('s.service_description')
            ->addOrderBy('s.service_id');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            /** @var list<RowTypeAlias> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();

            return $this->createServiceChoices($rows);
        }

        $this->applyPagination($qb, $pagination);

        // total across all pages: countMatching clones $qb and strips its sort/pagination
        $count = $this->countMatching($qb, 'COUNT(*)');

        /** @var list<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new InMemoryPaginator(
            items: $this->createServiceChoices($rows),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    /**
     * The query of the offered choices, without its selection, order or page; null when it can match nothing.
     */
    private function matching(ServiceChoiceCriteria $criteria): ?QueryBuilder
    {
        $scope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...), AccessGroupId::class);
        if ($scope->allowsNothing()) {
            return null;
        }

        $qb = $this->connection->createQueryBuilder();

        // Each service is offered on the lowest id among the named regular hosts it is directly linked to and the
        // actor can see. A blank name is unnamed too: the name columns' PAD SPACE collation makes it equal to ''.
        $hosts = $this->connection->createQueryBuilder();
        $hosts->select('hsr.service_service_id AS service_id', 'MIN(hsr.host_host_id) AS host_id')
            ->from('host_service_relation', 'hsr')
            ->innerJoin(
                'hsr',
                'host',
                'lh',
                "lh.host_id = hsr.host_host_id AND lh.host_register = '1' AND lh.host_name IS NOT NULL AND lh.host_name != ''",
            )
            ->groupBy('hsr.service_service_id');
        if (! $scope->isUnrestricted()) {
            $granted = $this->connection->createQueryBuilder();
            $granted->select('1')
                ->from($this->connection->quoteSingleIdentifier($this->realTimeDatabaseName) . '.centreon_acl', 'acl')
                ->where($qb->expr()->in('acl.group_id', $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER)))
                ->andWhere('acl.host_id = hsr.host_host_id')
                ->andWhere('acl.service_id = hsr.service_service_id');
            $hosts->where('EXISTS (' . $granted->getSQL() . ')');
        }

        if (($serviceIds = $criteria->getServiceIds()) instanceof Collection) {
            $idValues = array_values(array_map(static fn (ServiceId $id): int => $id->value, $serviceIds->toArray()));
            if ($idValues === []) {
                return null;
            }
            $hosts->andWhere($hosts->expr()->in(
                'hsr.service_service_id',
                $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER),
            ));
        }

        $qb->from('(' . $hosts->getSQL() . ')', 'offered')
            ->innerJoin('offered', 'host', 'h', 'h.host_id = offered.host_id')
            ->innerJoin('offered', 'service', 's', "s.service_id = offered.service_id AND s.service_register = '1'")
            // The service name is a nullable column: a nameless service is left out rather than failing the listing.
            ->where("s.service_description IS NOT NULL AND s.service_description != ''");

        if (($value = $criteria->getHostOrServiceName()) !== null) {
            $pattern = $qb->createNamedParameter('%' . addcslashes($value, '%_\\') . '%');
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('h.host_name', $pattern),
                $qb->expr()->like('s.service_description', $pattern),
            ));
        }

        return $qb;
    }

    /**
     * @param list<RowTypeAlias> $rows
     *
     * @return Collection<ServiceChoice>
     */
    private function createServiceChoices(array $rows): Collection
    {
        return new Collection(
            array_map(fn (array $row): ServiceChoice => $this->transformer->transform($row), $rows),
            ServiceChoice::class,
        );
    }
}
