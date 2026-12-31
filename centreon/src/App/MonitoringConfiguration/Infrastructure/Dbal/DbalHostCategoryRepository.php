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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\LinkedHostCounts;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Repository\Criteria\HostCategoryCriteria;
use App\MonitoringConfiguration\Domain\Repository\HostCategoryRepository;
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
 *   hc_id: int,
 *   hc_name: string,
 *   hc_alias?: string|null,
 *   hc_comment?: string|null,
 *   hc_activate?: string,
 *   host_ids?: list<int>,
 *   host_template_ids?: list<int>,
 * }
 */
final readonly class DbalHostCategoryRepository extends DbalRepository implements HostCategoryRepository
{
    use DbalCriteriaApplierTrait;
    public const TABLE_NAME = 'hostcategories';
    private const COLUMNS = ['hc.hc_id', 'hc.hc_name', 'hc.hc_alias', 'hc.hc_comment', 'hc.hc_activate'];

    /**
     * @param TransformerInterface<RowTypeAlias, HostCategory> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,

        #[Autowire(service: HostCategoryTransformer::class)]
        private TransformerInterface $transformer,

        private AccessScopeResolver $accessScopes,
    ) {
    }

    public function findNamesByIds(Collection $ids): Collection
    {
        $idValues = array_map(static fn (HostCategoryId $id): int => $id->value, $ids->toArray());
        if ($idValues === []) {
            return new Collection([], HostCategoryName::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('hc.hc_id', 'hc.hc_name')
            ->from(self::TABLE_NAME, 'hc')
            ->where('hc.level IS NULL') // a levelled row is a severity, not a category
            ->andWhere($qb->expr()->in('hc.hc_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        /** @var list<array{hc_id: int|string, hc_name: string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        // `hc_name` is nullable; a nameless row reads as "not found".
        $names = [];
        foreach ($rows as $row) {
            if (($name = (string) $row['hc_name']) !== '') {
                $names[(int) $row['hc_id']] = new HostCategoryName($name);
            }
        }

        return new Collection($names, HostCategoryName::class);
    }

    public function findAll(HostCategoryCriteria $criteria): \IteratorAggregate&\Countable
    {
        // An empty scope means the actor is restricted on host categories yet granted
        // none (e.g. their ACL points only at severities): they see nothing. Mirrors legacy, where
        // hasRestrictedAccessToHostCategories is true but findAllByAccessGroupIds returns no row.
        $scope = $criteria->accessScope($this->accessScopes->hostCategories(...), HostCategoryId::class);
        if ($scope->allowsNothing()) {
            return $this->emptyResult($criteria, HostCategory::class);
        }

        $qb = $this->createNamedCategoriesQuery();
        $qb->select(...self::COLUMNS);

        if (($name = $criteria->getName()) !== null) {
            $qb->andWhere($qb->expr()->like('hc.hc_name', $qb->createNamedParameter($this->containing($name))));
        }

        if (($alias = $criteria->getAlias()) !== null) {
            $qb->andWhere($qb->expr()->like('hc.hc_alias', $qb->createNamedParameter($this->containing($alias))));
        }

        if (($nameOrAlias = $criteria->getNameOrAlias()) !== null) {
            $pattern = $qb->createNamedParameter($this->containing($nameOrAlias));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('hc.hc_name', $pattern),
                $qb->expr()->like('hc.hc_alias', $pattern),
            ));
        }

        if (($activated = $criteria->getActivated()) !== null) {
            $qb->andWhere($qb->expr()->eq('hc.hc_activate', $qb->createNamedParameter($activated ? '1' : '0')));
        }

        if (! $scope->isUnrestricted()) {
            // findHostCategoryAccessScope only grants levelless categories, never a severity id.
            $qb->andWhere($qb->expr()->in(
                'hc.hc_id',
                $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER)
            ));
        }

        $this->applySort($qb, 'hc', $criteria);
        // the order without a sort, and the tie-breaker that keeps pages deterministic
        $qb->addOrderBy('hc.hc_id');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            /** @var array<RowTypeAlias> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();

            return $this->createHostCategories($rows);
        }

        $this->applyPagination($qb, $pagination);

        // total across all pages: countMatching clones $qb and strips its sort/pagination
        $count = $this->countMatching($qb, 'COUNT(hc.hc_id)');

        /** @var array<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new InMemoryPaginator(
            items: $this->createHostCategories($rows),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function findOne(HostCategoryId $id, ActingUser $actor): ?HostCategory
    {
        if (! $this->accessScopes->hostCategories($actor)->allows($id)) {
            return null;
        }

        $qb = $this->createNamedCategoriesQuery();
        $qb->select(...self::COLUMNS)
            ->andWhere($qb->expr()->eq('hc.hc_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)));

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();
        if ($row === false) {
            return null;
        }

        return $this->transformer->transform([
            ...$row,
            'host_ids' => $this->findLinkedHostIdValues($id, hostRegister: '1'),
            'host_template_ids' => $this->findLinkedHostIdValues($id, hostRegister: '0'),
        ]);
    }

    public function findLinkedHostCounts(Collection $ids, ActingUser $actor): Collection
    {
        $counts = [];
        foreach ($ids as $id) {
            $counts[$id->value] = new LinkedHostCounts();
        }

        $hostScope = $this->accessScopes->hosts($actor);
        if ($counts === [] || $hostScope->allowsNothing()) {
            return new Collection($counts, LinkedHostCounts::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select(
            'hcr.hostcategories_hc_id AS hc_id',
            "COUNT(DISTINCT CASE WHEN h.host_activate = '1' THEN h.host_id END) AS enabled",
            "COUNT(DISTINCT CASE WHEN h.host_activate = '0' THEN h.host_id END) AS disabled",
        )
            ->from('hostcategories_relation', 'hcr')
            ->innerJoin('hcr', 'host', 'h', "h.host_id = hcr.host_host_id AND h.host_register = '1'")
            ->where($qb->expr()->in(
                'hcr.hostcategories_hc_id',
                $qb->createNamedParameter(array_keys($counts), ArrayParameterType::INTEGER)
            ))
            ->groupBy('hcr.hostcategories_hc_id');

        if (! $hostScope->isUnrestricted()) {
            $qb->andWhere($qb->expr()->in(
                'h.host_id',
                $qb->createNamedParameter($hostScope->allowedIdValues(), ArrayParameterType::INTEGER)
            ));
        }

        /** @var list<array{hc_id: int|string, enabled: int|string, disabled: int|string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();
        foreach ($rows as $row) {
            $counts[(int) $row['hc_id']] = new LinkedHostCounts((int) $row['enabled'], (int) $row['disabled']);
        }

        return new Collection($counts, LinkedHostCounts::class);
    }

    public function isNameUsed(HostCategoryName $name, ?HostCategoryId $except = null): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'hc')
            ->where($qb->expr()->eq('hc.hc_name', $qb->createNamedParameter($name->value)))
            ->setMaxResults(1);
        if ($except instanceof HostCategoryId) {
            $qb->andWhere($qb->expr()->neq('hc.hc_id', $qb->createNamedParameter($except->value, ParameterType::INTEGER)));
        }

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function add(HostCategory $hostCategory): void
    {
        $this->connection->insert(self::TABLE_NAME, [
            'hc_name' => $hostCategory->name->value,
            'hc_alias' => $hostCategory->alias?->value,
            'hc_comment' => $hostCategory->comment?->value,
            'hc_activate' => $hostCategory->isActivated ? '1' : '0',
        ]);

        $id = (int) $this->connection->lastInsertId();
        if ($id === 0) {
            throw new \RuntimeException(sprintf('Unable to retrieve last insert ID for "%s".', self::TABLE_NAME));
        }
        $this->setId($hostCategory, new HostCategoryId($id));
        $this->insertLinks($hostCategory);
    }

    public function update(HostCategory $hostCategory): void
    {
        $id = $hostCategory->id()->value;
        $this->connection->update(self::TABLE_NAME, [
            'hc_name' => $hostCategory->name->value,
            'hc_alias' => $hostCategory->alias?->value,
            'hc_comment' => $hostCategory->comment?->value,
            'hc_activate' => $hostCategory->isActivated ? '1' : '0',
        ], ['hc_id' => $id]);

        // Only the links to hosts and host templates, which the category holds: any other row is left alone.
        $qb = $this->connection->createQueryBuilder();
        $linkedHosts = $this->connection->createQueryBuilder()
            ->select('h.host_id')
            ->from('host', 'h')
            ->where("h.host_register IN ('0', '1')");
        $qb->delete('hostcategories_relation')
            ->where($qb->expr()->eq('hostcategories_hc_id', $qb->createNamedParameter($id, ParameterType::INTEGER)))
            ->andWhere($qb->expr()->in('host_host_id', $linkedHosts->getSQL()))
            ->executeStatement();

        $this->insertLinks($hostCategory);
    }

    public function updateActivationStatus(HostCategoryId $id, bool $isActivated): void
    {
        $this->connection->update(self::TABLE_NAME, ['hc_activate' => $isActivated ? '1' : '0'], ['hc_id' => $id->value]);
    }

    private function insertLinks(HostCategory $hostCategory): void
    {
        $hostIdValues = array_map(
            static fn (HostId|HostTemplateId $hostId): int => $hostId->value,
            [...$hostCategory->hostIds->toArray(), ...$hostCategory->hostTemplateIds->toArray()],
        );
        foreach ($hostIdValues as $hostIdValue) {
            $this->connection->insert('hostcategories_relation', [
                'hostcategories_hc_id' => $hostCategory->id()->value,
                'host_host_id' => $hostIdValue,
            ]);
        }
    }

    private function createNamedCategoriesQuery(): QueryBuilder
    {
        // A row carrying a level is a host severity. hc_name is nullable while HostCategoryName requires a non-empty
        // value: such a row is not a category the API can return, and must not fail a whole listing.
        return $this->connection->createQueryBuilder()
            ->from(self::TABLE_NAME, 'hc')
            ->where("hc.level IS NULL AND hc.hc_name IS NOT NULL AND hc.hc_name != ''");
    }

    /**
     * The hosts (`'1'`) or host templates (`'0'`) linked to the category, once each, ordered by id.
     *
     * @param '0'|'1' $hostRegister
     *
     * @return list<int>
     */
    private function findLinkedHostIdValues(HostCategoryId $id, string $hostRegister): array
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('DISTINCT h.host_id')
            ->from('hostcategories_relation', 'hcr')
            ->innerJoin('hcr', 'host', 'h', 'h.host_id = hcr.host_host_id AND h.host_register = ' . $qb->createNamedParameter($hostRegister))
            ->where($qb->expr()->eq('hcr.hostcategories_hc_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->orderBy('h.host_id');

        /** @var list<int|string> $hostIds */
        $hostIds = $qb->executeQuery()->fetchFirstColumn();

        return array_map(static fn (int|string $hostId): int => (int) $hostId, $hostIds);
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
     * @return Collection<HostCategory>
     */
    private function createHostCategories(array $rows): Collection
    {
        return new Collection(
            array_map(
                fn (array $row): HostCategory => $this->transformer->transform($row),
                $rows
            ),
            HostCategory::class
        );
    }
}
