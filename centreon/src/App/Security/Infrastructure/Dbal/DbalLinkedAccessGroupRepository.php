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

use App\Security\Domain\Aggregate\LinkedAccessGroup;
use App\Security\Domain\Repository\LinkedAccessGroupRepository;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DbalLinkedAccessGroupRepository extends DbalRepository implements LinkedAccessGroupRepository
{
    use DbalCriteriaApplierTrait;

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
    ) {
    }

    public function findByIds(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection([], LinkedAccessGroup::class);
        }

        $qb = $this->selectAccessGroups();
        $qb->andWhere($qb->expr()->in('g.acl_group_id', $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)));

        return $this->createAccessGroups($qb);
    }

    public function findChoices(?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable
    {
        $qb = $this->selectAccessGroups();

        if ($name !== null) {
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('g.acl_group_name', $qb->createNamedParameter($this->containing($name))),
                $qb->expr()->like('g.acl_group_name', $qb->createNamedParameter($this->containing(LegacyText::encode($name)))),
            ));
        }

        if (! $pagination instanceof Pagination) {
            return $this->createAccessGroups($qb);
        }

        $this->applyPagination($qb, $pagination);

        return new InMemoryPaginator(
            items: $this->createAccessGroups($qb),
            totalItems: $this->countMatching($qb, 'COUNT(g.acl_group_id)'),
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    private function selectAccessGroups(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('g.acl_group_id AS id', "COALESCE(g.acl_group_name, '') AS name")
            ->from('acl_groups', 'g')
            ->where('g.cloud_specific = 0')
            ->orderBy('g.acl_group_name', 'ASC')
            ->addOrderBy('g.acl_group_id', 'ASC');
    }

    /**
     * @return Collection<LinkedAccessGroup>
     */
    private function createAccessGroups(QueryBuilder $qb): Collection
    {
        /** @var list<array{id: int|string, name: string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(
            array_map(static fn (array $row): LinkedAccessGroup => new LinkedAccessGroup((int) $row['id'], LegacyText::decode($row['name'])), $rows),
            LinkedAccessGroup::class,
        );
    }

    private function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }
}
