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
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\MenuPageRightEnum;
use App\Security\Domain\Aggregate\MenuPageRights;
use App\Security\Domain\Exception\MenuAccessNotFoundException;
use App\Security\Domain\Repository\Criteria\MenuAccessCriteria;
use App\Security\Domain\Repository\MenuAccessRepository;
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
 *   acl_topo_id: int|string,
 *   acl_topo_name: string,
 *   acl_topo_alias: string|null,
 *   acl_comments: string|null,
 *   acl_topo_activate: string|null,
 *   access_group_ids: list<int>,
 *   page_rights: array<int, MenuPageRightEnum>,
 * }
 */
final readonly class DbalMenuAccessRepository extends DbalRepository implements MenuAccessRepository
{
    use DbalCriteriaApplierTrait;
    private const TABLE_NAME = 'acl_topology';
    private const GROUP_TABLE_NAME = 'acl_group_topology_relations';
    private const PAGE_TABLE_NAME = 'acl_topology_relations';
    private const READ_WRITE = 1;
    private const READ_ONLY = 2;

    /**
     * @param TransformerInterface<RowTypeAlias, MenuAccess> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: MenuAccessTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function findAll(MenuAccessCriteria $criteria): \IteratorAggregate&\Countable
    {
        $qb = $this->selectMenuAccesses();

        if (($search = $criteria->getSearch()) !== null) {
            $value = $qb->createNamedParameter($this->containing($search));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('m.acl_topo_name', $value),
                $qb->expr()->like('m.acl_topo_alias', $value),
            ));
        }

        if (($isActivated = $criteria->getActivated()) !== null) {
            // The column is nullable: a menu access without a status is a disabled one.
            $qb->andWhere(sprintf("COALESCE(m.acl_topo_activate, '0') %s '1'", $isActivated ? '=' : '!='));
        }

        $this->applySort($qb, 'm', $criteria);
        // what makes the page order deterministic between two equal sort keys
        $qb->addOrderBy('m.acl_topo_id', 'ASC');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            return $this->createMenuAccesses($qb);
        }

        $this->applyPagination($qb, $pagination);

        return new InMemoryPaginator(
            items: $this->createMenuAccesses($qb),
            totalItems: $this->countMatching($qb, 'COUNT(m.acl_topo_id)'),
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function getById(MenuAccessId $id): MenuAccess
    {
        foreach ($this->findByIds(new Collection([$id], MenuAccessId::class)) as $menuAccess) {
            return $menuAccess;
        }

        throw new MenuAccessNotFoundException($id->value);
    }

    public function findByIds(Collection $ids): Collection
    {
        $idValues = array_map(static fn (MenuAccessId $id): int => $id->value, $ids->toArray());
        $qb = $this->selectMenuAccesses();
        $qb->andWhere($qb->expr()->in('m.acl_topo_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        return $this->createMenuAccesses($qb);
    }

    public function isNameUsed(MenuAccessName $name, ?MenuAccessId $excludingId = null): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'm')
            ->where($qb->expr()->eq('m.acl_topo_name', $qb->createNamedParameter($name->value)))
            ->setMaxResults(1);

        if ($excludingId instanceof MenuAccessId) {
            $qb->andWhere($qb->expr()->neq('m.acl_topo_id', $qb->createNamedParameter($excludingId->value, ParameterType::INTEGER)));
        }

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function findAccessGroups(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection([], LinkedAccessGroup::class);
        }

        $qb = $this->selectAccessGroups();
        $qb->andWhere($qb->expr()->in('g.acl_group_id', $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)));

        return $this->createAccessGroups($qb);
    }

    public function findAccessGroupChoices(?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable
    {
        $qb = $this->selectAccessGroups();

        if ($name !== null) {
            $qb->andWhere($qb->expr()->like('g.acl_group_name', $qb->createNamedParameter($this->containing($name))));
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

    public function add(MenuAccess $menuAccess): void
    {
        $this->insertMenuAccess($menuAccess);
        $this->insertAccessGroups($menuAccess->id(), $menuAccess->accessGroupIds);
        $this->insertPageRights($menuAccess->id(), $menuAccess->pageRights);
    }

    public function addCopy(MenuAccess $copy, MenuAccessId $originalId): void
    {
        $this->insertMenuAccess($copy);
        $this->insertPageRights($copy->id(), $copy->pageRights);

        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO acl_group_topology_relations (acl_group_id, acl_topology_id)
                SELECT DISTINCT l.acl_group_id, :copyId
                FROM acl_group_topology_relations l
                WHERE l.acl_topology_id = :originalId
                SQL,
            ['copyId' => $copy->id()->value, 'originalId' => $originalId->value],
            ['copyId' => ParameterType::INTEGER, 'originalId' => ParameterType::INTEGER],
        );
    }

    public function update(MenuAccess $menuAccess, MenuAccess $previous): void
    {
        $id = $menuAccess->id();
        $this->connection->update(self::TABLE_NAME, $this->columns($menuAccess), ['acl_topo_id' => $id->value]);

        // Only what changed: the links left out of the reads stay in place.
        $this->deleteLinks(self::GROUP_TABLE_NAME, 'acl_topology_id', $id, 'acl_group_id', array_diff($previous->accessGroupIds, $menuAccess->accessGroupIds));
        $this->insertAccessGroups($id, array_diff($menuAccess->accessGroupIds, $previous->accessGroupIds));

        $this->deleteLinks(self::PAGE_TABLE_NAME, 'acl_topo_id', $id, 'topology_topology_id', $previous->pageRights->without($menuAccess->pageRights)->pageIds());
        $this->insertPageRights($id, $menuAccess->pageRights->without($previous->pageRights));
    }

    public function delete(MenuAccessId $id): void
    {
        // The links and the rights go with it through their foreign key.
        $this->connection->delete(self::TABLE_NAME, ['acl_topo_id' => $id->value]);
    }

    public function refreshMemberSessions(MenuAccessId $id): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->update('session')
            ->set('update_acl', "'1'")
            ->where($qb->expr()->or(
                'user_id IN (
                    SELECT gc.contact_contact_id
                    FROM acl_group_contacts_relations gc
                    INNER JOIN acl_group_topology_relations gt
                        ON gt.acl_group_id = gc.acl_group_id
                    WHERE gt.acl_topology_id = :id
                )',
                'user_id IN (
                    SELECT cgc.contact_contact_id
                    FROM contactgroup_contact_relation cgc
                    INNER JOIN acl_group_contactgroups_relations gcg
                        ON gcg.cg_cg_id = cgc.contactgroup_cg_id
                    INNER JOIN acl_group_topology_relations gt
                        ON gt.acl_group_id = gcg.acl_group_id
                    WHERE gt.acl_topology_id = :id
                )',
            ))
            ->setParameter('id', $id->value, ParameterType::INTEGER)
            ->executeStatement();
    }

    /**
     * Leaves out the rows without a name: one malformed row must not fail a whole listing.
     */
    private function selectMenuAccesses(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('m.acl_topo_id', 'm.acl_topo_name', 'm.acl_topo_alias', 'm.acl_comments', 'm.acl_topo_activate')
            ->from(self::TABLE_NAME, 'm')
            ->where("m.acl_topo_name IS NOT NULL AND m.acl_topo_name != ''");
    }

    /**
     * @return Collection<MenuAccess>
     */
    private function createMenuAccesses(QueryBuilder $qb): Collection
    {
        /** @var list<array{acl_topo_id: int|string, acl_topo_name: string, acl_topo_alias: string|null, acl_comments: string|null, acl_topo_activate: string|null}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();
        $ids = array_map(static fn (array $row): int => (int) $row['acl_topo_id'], $rows);
        $accessGroupIds = $this->findAccessGroupIds($ids);
        $pageRights = $this->findPageRights($ids);

        return new Collection(
            array_map(
                fn (array $row): MenuAccess => $this->transformer->transform([
                    ...$row,
                    'access_group_ids' => $accessGroupIds[(int) $row['acl_topo_id']] ?? [],
                    'page_rights' => $pageRights[(int) $row['acl_topo_id']] ?? [],
                ]),
                $rows,
            ),
            MenuAccess::class,
        );
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<int>> by menu access id
     */
    private function findAccessGroupIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('l.acl_topology_id', 'l.acl_group_id')
            ->from(self::GROUP_TABLE_NAME, 'l')
            ->innerJoin('l', 'acl_groups', 'g', 'g.acl_group_id = l.acl_group_id AND g.cloud_specific = 0')
            ->where($qb->expr()->in('l.acl_topology_id', $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)));

        /** @var list<array{acl_topology_id: int|string, acl_group_id: int|string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $groupIds = [];
        foreach ($rows as $row) {
            $groupIds[(int) $row['acl_topology_id']][] = (int) $row['acl_group_id'];
        }

        return $groupIds;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<int, MenuPageRightEnum>> by menu access id, then by page id
     */
    private function findPageRights(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        // Nothing makes a page unique in a menu access: the widest right applies, as when the menus are computed.
        $qb = $this->connection->createQueryBuilder();
        $qb->select('r.acl_topo_id', 'r.topology_topology_id', 'MIN(r.access_right) AS access_right')
            ->from(self::PAGE_TABLE_NAME, 'r')
            ->where($qb->expr()->in('r.acl_topo_id', $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)))
            ->andWhere(sprintf('r.access_right IN (%d, %d)', self::READ_WRITE, self::READ_ONLY))
            ->andWhere('r.topology_topology_id IS NOT NULL')
            ->groupBy('r.acl_topo_id', 'r.topology_topology_id');

        /** @var list<array{acl_topo_id: int|string, topology_topology_id: int|string, access_right: int|string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $rights = [];
        foreach ($rows as $row) {
            $rights[(int) $row['acl_topo_id']][(int) $row['topology_topology_id']] = (int) $row['access_right'] === self::READ_WRITE
                ? MenuPageRightEnum::ReadWrite
                : MenuPageRightEnum::ReadOnly;
        }

        return $rights;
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
            array_map(static fn (array $row): LinkedAccessGroup => new LinkedAccessGroup((int) $row['id'], $row['name']), $rows),
            LinkedAccessGroup::class,
        );
    }

    private function insertMenuAccess(MenuAccess $menuAccess): void
    {
        $this->connection->insert(self::TABLE_NAME, $this->columns($menuAccess));

        $this->setId($menuAccess, new MenuAccessId((int) $this->connection->lastInsertId()));
    }

    /**
     * @param array<int> $groupIds
     */
    private function insertAccessGroups(MenuAccessId $id, array $groupIds): void
    {
        foreach ($groupIds as $groupId) {
            $this->connection->insert(self::GROUP_TABLE_NAME, ['acl_topology_id' => $id->value, 'acl_group_id' => $groupId]);
        }
    }

    private function insertPageRights(MenuAccessId $id, MenuPageRights $rights): void
    {
        if ($rights->byPageId === []) {
            return;
        }

        $rows = [];
        foreach ($rights->byPageId as $pageId => $right) {
            $rows[] = sprintf('(%d, %d, %d)', $id->value, $pageId, $right === MenuPageRightEnum::ReadWrite ? self::READ_WRITE : self::READ_ONLY);
        }

        $this->connection->executeStatement(
            'INSERT INTO acl_topology_relations (acl_topo_id, topology_topology_id, access_right) VALUES ' . implode(', ', $rows),
        );
    }

    /**
     * @param array<int> $targetIds
     */
    private function deleteLinks(string $table, string $idColumn, MenuAccessId $id, string $targetColumn, array $targetIds): void
    {
        if ($targetIds === []) {
            return;
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->delete($table)
            ->where($qb->expr()->eq($idColumn, $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->andWhere($qb->expr()->in($targetColumn, $qb->createNamedParameter(array_values($targetIds), ArrayParameterType::INTEGER)))
            ->executeStatement();
    }

    /**
     * @return array<string, string>
     */
    private function columns(MenuAccess $menuAccess): array
    {
        return [
            'acl_topo_name' => $menuAccess->name->value,
            'acl_topo_alias' => $menuAccess->alias,
            'acl_comments' => $menuAccess->comment,
            'acl_topo_activate' => $menuAccess->isActivated ? '1' : '0',
        ];
    }

    private function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }
}
