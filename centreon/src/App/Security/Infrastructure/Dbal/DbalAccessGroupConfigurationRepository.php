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

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupLinkTarget;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Exception\AccessGroupNotFoundException;
use App\Security\Domain\Repository\AccessGroupConfigurationRepository;
use App\Security\Domain\Repository\Criteria\AccessGroupCriteria;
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
 *   acl_group_id: int|string,
 *   acl_group_name: string,
 *   acl_group_alias: string|null,
 *   acl_group_activate: string|null,
 *   links: array<string, list<int>>,
 * }
 */
final readonly class DbalAccessGroupConfigurationRepository extends DbalRepository implements AccessGroupConfigurationRepository
{
    use DbalCriteriaApplierTrait;
    private const TABLE_NAME = 'acl_groups';

    /** Has the `centAcl` cron compute the accesses of the group on its next run. */
    private const TO_COMPUTE = ['acl_group_changed' => '1'];

    /**
     * @param TransformerInterface<RowTypeAlias, AccessGroup> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: AccessGroupTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function findAll(AccessGroupCriteria $criteria): \IteratorAggregate&\Countable
    {
        $qb = $this->selectAccessGroups();

        if (($search = $criteria->getSearch()) !== null) {
            $value = $qb->createNamedParameter($this->containing($search));
            $encodedValue = $qb->createNamedParameter($this->containing(LegacyText::encode($search)));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('g.acl_group_name', $value),
                $qb->expr()->like('g.acl_group_alias', $value),
                $qb->expr()->like('g.acl_group_name', $encodedValue),
                $qb->expr()->like('g.acl_group_alias', $encodedValue),
            ));
        }

        if (($isActivated = $criteria->getActivated()) !== null) {
            // The column is nullable: a group without a status is a disabled one.
            $qb->andWhere(sprintf("COALESCE(g.acl_group_activate, '0') %s '1'", $isActivated ? '=' : '!='));
        }

        $this->applySort($qb, 'g', $criteria);
        // what makes the page order deterministic between two equal sort keys
        $qb->addOrderBy('g.acl_group_id', 'ASC');

        $pagination = $criteria->getPagination();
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

    public function getById(AccessGroupId $id): AccessGroup
    {
        foreach ($this->findByIds(new Collection([$id], AccessGroupId::class)) as $accessGroup) {
            return $accessGroup;
        }

        throw new AccessGroupNotFoundException($id->value);
    }

    public function findByIds(Collection $ids): Collection
    {
        $qb = $this->selectAccessGroups();
        $qb->andWhere($qb->expr()->in('g.acl_group_id', $qb->createNamedParameter($this->idValues($ids), ArrayParameterType::INTEGER)));

        return $this->createAccessGroups($qb);
    }

    public function isNameUsed(AccessGroupName $name, ?AccessGroupId $excludingId = null): bool
    {
        // The Cloud rules are included: the name is unique in the whole table.
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'g')
            ->where($qb->expr()->in(
                'g.acl_group_name',
                $qb->createNamedParameter([$name->value, LegacyText::encode($name->value)], ArrayParameterType::STRING),
            ))
            ->setMaxResults(1);

        if ($excludingId instanceof AccessGroupId) {
            $qb->andWhere($qb->expr()->neq('g.acl_group_id', $qb->createNamedParameter($excludingId->value, ParameterType::INTEGER)));
        }

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function findLinkTargets(AccessGroupLinkTypeEnum $type, array $ids): Collection
    {
        if ($ids === []) {
            return new Collection([], AccessGroupLinkTarget::class);
        }

        $qb = $this->selectLinkTargets($type);
        $qb->andWhere($qb->expr()->in('t.' . AccessGroupLinkTable::of($type)->targetIdColumn, $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)));

        return $this->createLinkTargets($qb);
    }

    public function findLinkChoices(AccessGroupLinkTypeEnum $type, ?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable
    {
        $table = AccessGroupLinkTable::of($type);
        $qb = $this->selectLinkTargets($type);

        if ($type === AccessGroupLinkTypeEnum::Contact) {
            $qb->andWhere("t.contact_admin = '0'");
        }

        if ($name !== null) {
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('t.' . $table->targetNameColumn, $qb->createNamedParameter($this->containing($name))),
                $qb->expr()->like('t.' . $table->targetNameColumn, $qb->createNamedParameter($this->containing(LegacyText::encode($name)))),
            ));
        }

        if (! $pagination instanceof Pagination) {
            return $this->createLinkTargets($qb);
        }

        $this->applyPagination($qb, $pagination);

        return new InMemoryPaginator(
            items: $this->createLinkTargets($qb),
            totalItems: $this->countMatching($qb, "COUNT(t.{$table->targetIdColumn})"),
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function countIdentityProviderRules(Collection $ids): array
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('r.access_group_id', 'COUNT(*) AS total')
            ->from('security_provider_access_group_relation', 'r')
            ->where($qb->expr()->in('r.access_group_id', $qb->createNamedParameter($this->idValues($ids), ArrayParameterType::INTEGER)))
            ->groupBy('r.access_group_id');

        /** @var list<array{access_group_id: int|string, total: int|string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['access_group_id']] = (int) $row['total'];
        }

        return $counts;
    }

    public function canStoreName(AccessGroupName $name): bool
    {
        return mb_strlen(LegacyText::toStoredName($name->value)) <= AccessGroupName::MAX_LENGTH;
    }

    public function add(AccessGroup $accessGroup): void
    {
        $this->insertAccessGroup($accessGroup);
        $this->insertLinks($accessGroup->id(), $accessGroup->links);
    }

    public function addCopy(AccessGroup $copy, AccessGroupId $originalId): void
    {
        $this->insertAccessGroup($copy);
        $this->connection->executeStatement(
            <<<'SQL'
                UPDATE acl_groups copy
                INNER JOIN acl_groups original ON original.acl_group_id = :originalId
                SET copy.acl_group_alias = original.acl_group_alias
                WHERE copy.acl_group_id = :copyId
                SQL,
            ['copyId' => $copy->id()->value, 'originalId' => $originalId->value],
            ['copyId' => ParameterType::INTEGER, 'originalId' => ParameterType::INTEGER],
        );

        foreach (AccessGroupLinkTypeEnum::cases() as $type) {
            $table = AccessGroupLinkTable::of($type);
            $this->connection->executeStatement(
                <<<SQL
                    INSERT INTO {$table->name} (acl_group_id, {$table->idColumn})
                    SELECT DISTINCT :copyId, l.{$table->idColumn}
                    FROM {$table->name} l
                    WHERE l.acl_group_id = :originalId
                    SQL,
                ['copyId' => $copy->id()->value, 'originalId' => $originalId->value],
                ['copyId' => ParameterType::INTEGER, 'originalId' => ParameterType::INTEGER],
            );
        }
    }

    public function update(AccessGroup $accessGroup, AccessGroup $previous): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->update(self::TABLE_NAME)
            ->where($qb->expr()->eq('acl_group_id', $qb->createNamedParameter($accessGroup->id()->value, ParameterType::INTEGER)));
        // Only what changed: a concurrent change of another property is not undone, the links left out of the reads stay.
        $changes = array_diff_assoc($this->columns($accessGroup), $this->columns($previous));
        foreach ([...$changes, ...self::TO_COMPUTE] as $column => $value) {
            $qb->set($column, $qb->createNamedParameter($value));
        }
        $qb->executeStatement();

        $this->deleteLinks($accessGroup->id(), $previous->links->without($accessGroup->links));
        $this->insertLinks($accessGroup->id(), $accessGroup->links->without($previous->links));
    }

    public function delete(AccessGroupId $id): void
    {
        // The other links go with the group through their foreign key; this table has none.
        $this->connection->delete('acl_group_actions_relations', ['acl_group_id' => $id->value]);
        $this->connection->delete(self::TABLE_NAME, ['acl_group_id' => $id->value]);
    }

    public function refreshMemberSessions(AccessGroupId $id): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->update('session')
            ->set('update_acl', "'1'")
            ->where($qb->expr()->or(
                'user_id IN (
                    SELECT gc.contact_contact_id
                    FROM acl_group_contacts_relations gc
                    WHERE gc.acl_group_id = :id
                )',
                'user_id IN (
                    SELECT cgc.contact_contact_id
                    FROM contactgroup_contact_relation cgc
                    INNER JOIN acl_group_contactgroups_relations gcg
                        ON gcg.cg_cg_id = cgc.contactgroup_cg_id
                    WHERE gcg.acl_group_id = :id
                )',
            ))
            ->setParameter('id', $id->value, ParameterType::INTEGER)
            ->executeStatement();
    }

    /**
     * Leaves out the rows without a name: one malformed row must not fail a whole listing.
     */
    private function selectAccessGroups(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('g.acl_group_id', 'g.acl_group_name', 'g.acl_group_alias', 'g.acl_group_activate')
            ->from(self::TABLE_NAME, 'g')
            ->where("g.cloud_specific = 0 AND g.acl_group_name IS NOT NULL AND g.acl_group_name != ''");
    }

    /**
     * @return Collection<AccessGroup>
     */
    private function createAccessGroups(QueryBuilder $qb): Collection
    {
        /** @var list<array{acl_group_id: int|string, acl_group_name: string, acl_group_alias: string|null, acl_group_activate: string|null}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();
        $links = $this->findLinks(array_map(static fn (array $row): int => (int) $row['acl_group_id'], $rows));

        return new Collection(
            array_map(
                fn (array $row): AccessGroup => $this->transformer->transform([...$row, 'links' => $links[(int) $row['acl_group_id']] ?? []]),
                $rows,
            ),
            AccessGroup::class,
        );
    }

    /**
     * @param list<int> $groupIds
     *
     * @return array<int, array<string, list<int>>> by group id, then by link type value
     */
    private function findLinks(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        $links = [];
        foreach (AccessGroupLinkTypeEnum::cases() as $type) {
            $table = AccessGroupLinkTable::of($type);
            $qb = $this->connection->createQueryBuilder();
            $qb->select('l.acl_group_id AS group_id', "l.{$table->idColumn} AS target_id")
                ->from($table->name, 'l')
                ->innerJoin('l', $table->targetTable, 't', "t.{$table->targetIdColumn} = l.{$table->idColumn}")
                ->where($qb->expr()->in('l.acl_group_id', $qb->createNamedParameter($groupIds, ArrayParameterType::INTEGER)))
                ->andWhere($table->targetCondition);

            /** @var list<array{group_id: int|string, target_id: int|string}> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();
            foreach ($rows as $row) {
                $links[(int) $row['group_id']][$type->value][] = (int) $row['target_id'];
            }
        }

        return $links;
    }

    private function selectLinkTargets(AccessGroupLinkTypeEnum $type): QueryBuilder
    {
        $table = AccessGroupLinkTable::of($type);
        $name = "COALESCE(t.{$table->targetNameColumn}, '')";
        $qb = $this->connection->createQueryBuilder();

        if ($type === AccessGroupLinkTypeEnum::ContactGroup) {
            // Two servers can hold groups of the same name: shown as the legacy pages do.
            $name = "CONCAT({$name}, IF(ar.ar_id IS NULL, '', CONCAT(' (LDAP : ', ar.ar_name, ')')))";
            $qb->leftJoin('t', 'auth_ressource', 'ar', "ar.ar_id = t.ar_id AND t.cg_type = 'ldap'");
        }

        return $qb
            ->select(
                "t.{$table->targetIdColumn} AS id",
                "{$name} AS name",
                ($type === AccessGroupLinkTypeEnum::Contact ? 't.contact_admin' : "'0'") . ' AS is_admin',
            )
            ->from($table->targetTable, 't')
            ->where($table->targetCondition)
            ->orderBy("t.{$table->targetNameColumn}", 'ASC')
            ->addOrderBy("t.{$table->targetIdColumn}", 'ASC');
    }

    /**
     * @return Collection<AccessGroupLinkTarget>
     */
    private function createLinkTargets(QueryBuilder $qb): Collection
    {
        /** @var list<array{id: int|string, name: string, is_admin: string|null}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(
            array_map(
                static fn (array $row): AccessGroupLinkTarget => new AccessGroupLinkTarget((int) $row['id'], LegacyText::decode($row['name']), $row['is_admin'] === '1'),
                $rows,
            ),
            AccessGroupLinkTarget::class,
        );
    }

    private function insertAccessGroup(AccessGroup $accessGroup): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->insert(self::TABLE_NAME);
        foreach ([...$this->columns($accessGroup), ...self::TO_COMPUTE] as $column => $value) {
            $qb->setValue($column, $qb->createNamedParameter($value));
        }
        $qb->executeStatement();

        $this->setId($accessGroup, new AccessGroupId((int) $this->connection->lastInsertId()));
    }

    private function insertLinks(AccessGroupId $id, AccessGroupLinks $links): void
    {
        foreach (AccessGroupLinkTypeEnum::cases() as $type) {
            $table = AccessGroupLinkTable::of($type);
            foreach ($links->of($type) as $targetId) {
                $this->connection->insert($table->name, ['acl_group_id' => $id->value, $table->idColumn => $targetId]);
            }
        }
    }

    private function deleteLinks(AccessGroupId $id, AccessGroupLinks $links): void
    {
        foreach (AccessGroupLinkTypeEnum::cases() as $type) {
            $targetIds = $links->of($type);
            if ($targetIds === []) {
                continue;
            }

            $table = AccessGroupLinkTable::of($type);
            $qb = $this->connection->createQueryBuilder();
            $qb->delete($table->name)
                ->where($qb->expr()->eq('acl_group_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
                ->andWhere($qb->expr()->in($table->idColumn, $qb->createNamedParameter($targetIds, ArrayParameterType::INTEGER)))
                ->executeStatement();
        }
    }

    /**
     * @return array<string, string>
     */
    private function columns(AccessGroup $accessGroup): array
    {
        return [
            'acl_group_name' => LegacyText::toStoredName($accessGroup->name->value),
            'acl_group_alias' => $accessGroup->alias,
            'acl_group_activate' => $accessGroup->isActivated ? '1' : '0',
        ];
    }

    /**
     * @param Collection<AccessGroupId> $ids
     *
     * @return list<int>
     */
    private function idValues(Collection $ids): array
    {
        return array_values(array_map(static fn (AccessGroupId $id): int => $id->value, $ids->toArray()));
    }

    private function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }
}
