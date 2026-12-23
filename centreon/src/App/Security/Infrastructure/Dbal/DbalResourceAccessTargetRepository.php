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

use App\Security\Domain\Aggregate\ResourceAccessTarget;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Repository\ResourceAccessTargetRepository;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DbalResourceAccessTargetRepository extends DbalRepository implements ResourceAccessTargetRepository
{
    use DbalCriteriaApplierTrait;

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
    ) {
    }

    public function findByIds(ResourceAccessTargetTypeEnum $type, array $ids): Collection
    {
        if ($ids === []) {
            return new Collection([], ResourceAccessTarget::class);
        }

        $qb = $this->selectTargets($type);
        $qb->andWhere($qb->expr()->in('t.' . ResourceAccessTargetTable::of($type)->targetIdColumn, $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)));

        return $this->createTargets($qb);
    }

    public function findChoices(ResourceAccessTargetTypeEnum $type, ?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable
    {
        $table = ResourceAccessTargetTable::of($type);
        $qb = $this->selectTargets($type);

        if ($name !== null) {
            $qb->andWhere($qb->expr()->like("t.{$table->targetNameColumn}", $qb->createNamedParameter($this->containing($name))));
        }

        if (! $pagination instanceof Pagination) {
            return $this->createTargets($qb);
        }

        $this->applyPagination($qb, $pagination);

        return new InMemoryPaginator(
            items: $this->createTargets($qb),
            totalItems: $this->countMatching($qb, "COUNT(t.{$table->targetIdColumn})"),
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    private function selectTargets(ResourceAccessTargetTypeEnum $type): QueryBuilder
    {
        $table = ResourceAccessTargetTable::of($type);

        return $this->connection->createQueryBuilder()
            ->select("t.{$table->targetIdColumn} AS id", "COALESCE(t.{$table->targetNameColumn}, '') AS name")
            ->from($table->targetTable, 't')
            ->where($table->condition)
            ->orderBy("t.{$table->targetNameColumn}", 'ASC')
            ->addOrderBy("t.{$table->targetIdColumn}", 'ASC');
    }

    /**
     * @return Collection<ResourceAccessTarget>
     */
    private function createTargets(QueryBuilder $qb): Collection
    {
        /** @var list<array{id: int|string, name: string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(
            array_map(static fn (array $row): ResourceAccessTarget => new ResourceAccessTarget((int) $row['id'], $row['name']), $rows),
            ResourceAccessTarget::class,
        );
    }

    private function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }
}
