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

use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Exception\ActionAccessNotFoundException;
use App\Security\Domain\Repository\ActionAccessRepository;
use App\Security\Domain\Repository\Criteria\ActionAccessCriteria;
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
 *   acl_action_id: int|string,
 *   acl_action_name: string,
 *   acl_action_description: string|null,
 *   acl_action_activate: string|null,
 *   access_group_ids: list<int>,
 *   actions: list<AccessActionEnum>,
 * }
 */
final readonly class DbalActionAccessRepository extends DbalRepository implements ActionAccessRepository
{
    use DbalCriteriaApplierTrait;
    private const TABLE_NAME = 'acl_actions';
    private const GROUP_TABLE_NAME = 'acl_group_actions_relations';
    private const ACTION_TABLE_NAME = 'acl_actions_rules';

    /**
     * @param TransformerInterface<RowTypeAlias, ActionAccess> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: ActionAccessTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function findAll(ActionAccessCriteria $criteria): \IteratorAggregate&\Countable
    {
        $qb = $this->selectActionAccesses();

        if (($search = $criteria->getSearch()) !== null) {
            $value = $qb->createNamedParameter($this->containing($search));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('m.acl_action_name', $value),
                $qb->expr()->like('m.acl_action_name', $qb->createNamedParameter($this->containing($this->encode($search)))),
                $qb->expr()->like('m.acl_action_description', $value),
                $qb->expr()->like('m.acl_action_description', $qb->createNamedParameter($this->containing($this->encode($search)))),
            ));
        }

        if (($isActivated = $criteria->getActivated()) !== null) {
            // The column is nullable: an action access without a status is a disabled one.
            $qb->andWhere(sprintf("COALESCE(m.acl_action_activate, '0') %s '1'", $isActivated ? '=' : '!='));
        }

        $this->applySort($qb, 'm', $criteria);
        // what makes the page order deterministic between two equal sort keys
        $qb->addOrderBy('m.acl_action_id', 'ASC');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            return $this->createActionAccesses($qb);
        }

        $this->applyPagination($qb, $pagination);

        return new InMemoryPaginator(
            items: $this->createActionAccesses($qb),
            totalItems: $this->countMatching($qb, 'COUNT(m.acl_action_id)'),
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function getById(ActionAccessId $id): ActionAccess
    {
        foreach ($this->findByIds(new Collection([$id], ActionAccessId::class)) as $actionAccess) {
            return $actionAccess;
        }

        throw new ActionAccessNotFoundException($id->value);
    }

    public function findByIds(Collection $ids): Collection
    {
        $idValues = array_map(static fn (ActionAccessId $id): int => $id->value, $ids->toArray());
        $qb = $this->selectActionAccesses();
        $qb->andWhere($qb->expr()->in('m.acl_action_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        return $this->createActionAccesses($qb);
    }

    public function isNameUsed(ActionAccessName $name, ?ActionAccessId $excludingId = null): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'm')
            ->where($qb->expr()->in(
                'm.acl_action_name',
                $qb->createNamedParameter([$name->value, $this->encode($name->value)], ArrayParameterType::STRING),
            ))
            ->setMaxResults(1);

        if ($excludingId instanceof ActionAccessId) {
            $qb->andWhere($qb->expr()->neq('m.acl_action_id', $qb->createNamedParameter($excludingId->value, ParameterType::INTEGER)));
        }

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function canStoreName(ActionAccessName $name): bool
    {
        return mb_strlen($this->toStored($name->value)) <= ActionAccessName::MAX_LENGTH;
    }

    public function add(ActionAccess $actionAccess): void
    {
        $this->insertActionAccess($actionAccess);
        $this->insertAccessGroups($actionAccess->id(), $actionAccess->accessGroupIds);
        $this->insertActions($actionAccess->id(), $actionAccess->actions);
    }

    public function addCopy(ActionAccess $copy, ActionAccessId $originalId): void
    {
        $this->insertActionAccess($copy);
        $this->connection->executeStatement(
            <<<'SQL'
                UPDATE acl_actions copy
                INNER JOIN acl_actions original ON original.acl_action_id = :originalId
                SET copy.acl_action_description = original.acl_action_description
                WHERE copy.acl_action_id = :copyId
                SQL,
            ['copyId' => $copy->id()->value, 'originalId' => $originalId->value],
            ['copyId' => ParameterType::INTEGER, 'originalId' => ParameterType::INTEGER],
        );

        // From the stored ones: the reads leave some links and actions out.
        $ids = ['copyId' => $copy->id()->value, 'originalId' => $originalId->value];
        $types = ['copyId' => ParameterType::INTEGER, 'originalId' => ParameterType::INTEGER];
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO acl_actions_rules (acl_action_rule_id, acl_action_name)
                SELECT DISTINCT :copyId, r.acl_action_name
                FROM acl_actions_rules r
                WHERE r.acl_action_rule_id = :originalId
                SQL,
            $ids,
            $types,
        );
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO acl_group_actions_relations (acl_group_id, acl_action_id)
                SELECT DISTINCT l.acl_group_id, :copyId
                FROM acl_group_actions_relations l
                WHERE l.acl_action_id = :originalId
                SQL,
            $ids,
            $types,
        );
    }

    public function update(ActionAccess $actionAccess, ActionAccess $previous): void
    {
        $id = $actionAccess->id();

        // Only what changed: a concurrent change of another property is not undone, the links left out of the reads stay.
        $changes = array_diff_assoc($this->columns($actionAccess), $this->columns($previous));
        if ($changes !== []) {
            $this->connection->update(self::TABLE_NAME, $changes, ['acl_action_id' => $id->value]);
        }

        $this->deleteAccessGroups($id, array_diff($previous->accessGroupIds, $actionAccess->accessGroupIds));
        $this->insertAccessGroups($id, array_diff($actionAccess->accessGroupIds, $previous->accessGroupIds));

        foreach ($previous->actionsNotIn($actionAccess) as $action) {
            $this->connection->delete(self::ACTION_TABLE_NAME, ['acl_action_rule_id' => $id->value, 'acl_action_name' => $action->value]);
        }
        $this->insertActions($id, $actionAccess->actionsNotIn($previous));
    }

    public function delete(ActionAccessId $id): void
    {
        // The actions go with it through their foreign key, the links have none.
        $this->connection->delete(self::GROUP_TABLE_NAME, ['acl_action_id' => $id->value]);
        $this->connection->delete(self::TABLE_NAME, ['acl_action_id' => $id->value]);
    }

    public function refreshMemberSessions(ActionAccessId $id): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->update('session')
            ->set('update_acl', "'1'")
            ->where($qb->expr()->or(
                'user_id IN (
                    SELECT gc.contact_contact_id
                    FROM acl_group_contacts_relations gc
                    INNER JOIN acl_group_actions_relations gt
                        ON gt.acl_group_id = gc.acl_group_id
                    WHERE gt.acl_action_id = :id
                )',
                'user_id IN (
                    SELECT cgc.contact_contact_id
                    FROM contactgroup_contact_relation cgc
                    INNER JOIN acl_group_contactgroups_relations gcg
                        ON gcg.cg_cg_id = cgc.contactgroup_cg_id
                    INNER JOIN acl_group_actions_relations gt
                        ON gt.acl_group_id = gcg.acl_group_id
                    WHERE gt.acl_action_id = :id
                )',
            ))
            ->setParameter('id', $id->value, ParameterType::INTEGER)
            ->executeStatement();
    }

    /**
     * Leaves out the rows without a name: one malformed row must not fail a whole listing.
     */
    private function selectActionAccesses(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('m.acl_action_id', 'm.acl_action_name', 'm.acl_action_description', 'm.acl_action_activate')
            ->from(self::TABLE_NAME, 'm')
            ->where("m.acl_action_name IS NOT NULL AND m.acl_action_name != ''");
    }

    /**
     * @return Collection<ActionAccess>
     */
    private function createActionAccesses(QueryBuilder $qb): Collection
    {
        /** @var list<array{acl_action_id: int|string, acl_action_name: string, acl_action_description: string|null, acl_action_activate: string|null}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();
        $ids = array_map(static fn (array $row): int => (int) $row['acl_action_id'], $rows);
        $accessGroupIds = $this->findAccessGroupIds($ids);
        $actions = $this->findActions($ids);

        return new Collection(
            array_map(
                fn (array $row): ActionAccess => $this->transformer->transform([
                    ...$row,
                    'access_group_ids' => $accessGroupIds[(int) $row['acl_action_id']] ?? [],
                    'actions' => $actions[(int) $row['acl_action_id']] ?? [],
                ]),
                $rows,
            ),
            ActionAccess::class,
        );
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<int>> by action access id
     */
    private function findAccessGroupIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('l.acl_action_id', 'l.acl_group_id')
            ->from(self::GROUP_TABLE_NAME, 'l')
            ->innerJoin('l', 'acl_groups', 'g', 'g.acl_group_id = l.acl_group_id AND g.cloud_specific = 0')
            ->where($qb->expr()->in('l.acl_action_id', $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)));

        /** @var list<array{acl_action_id: int|string, acl_group_id: int|string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $groupIds = [];
        foreach ($rows as $row) {
            $groupIds[(int) $row['acl_action_id']][] = (int) $row['acl_group_id'];
        }

        return $groupIds;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<AccessActionEnum>> by action access id
     */
    private function findActions(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('r.acl_action_rule_id', 'r.acl_action_name')
            ->from(self::ACTION_TABLE_NAME, 'r')
            ->where($qb->expr()->in('r.acl_action_rule_id', $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)));

        /** @var list<array{acl_action_rule_id: int|string, acl_action_name: string|null}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $actions = [];
        foreach ($rows as $row) {
            $action = AccessActionEnum::tryFrom((string) $row['acl_action_name']);
            if ($action instanceof AccessActionEnum) {
                $actions[(int) $row['acl_action_rule_id']][] = $action;
            }
        }

        return $actions;
    }

    private function insertActionAccess(ActionAccess $actionAccess): void
    {
        $this->connection->insert(self::TABLE_NAME, $this->columns($actionAccess));

        $this->setId($actionAccess, new ActionAccessId((int) $this->connection->lastInsertId()));
    }

    /**
     * @param array<int> $groupIds
     */
    private function insertAccessGroups(ActionAccessId $id, array $groupIds): void
    {
        foreach ($groupIds as $groupId) {
            $this->connection->insert(self::GROUP_TABLE_NAME, ['acl_action_id' => $id->value, 'acl_group_id' => $groupId]);
        }
    }

    /**
     * @param list<AccessActionEnum> $actions
     */
    private function insertActions(ActionAccessId $id, array $actions): void
    {
        foreach ($actions as $action) {
            $this->connection->insert(self::ACTION_TABLE_NAME, ['acl_action_rule_id' => $id->value, 'acl_action_name' => $action->value]);
        }
    }

    /**
     * @param array<int> $groupIds
     */
    private function deleteAccessGroups(ActionAccessId $id, array $groupIds): void
    {
        if ($groupIds === []) {
            return;
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->delete(self::GROUP_TABLE_NAME)
            ->where($qb->expr()->eq('acl_action_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->andWhere($qb->expr()->in('acl_group_id', $qb->createNamedParameter(array_values($groupIds), ArrayParameterType::INTEGER)))
            ->executeStatement();
    }

    /**
     * @return array<string, string>
     */
    private function columns(ActionAccess $actionAccess): array
    {
        return [
            'acl_action_name' => $this->toStored($actionAccess->name->value),
            'acl_action_description' => $actionAccess->description,
            'acl_action_activate' => $actionAccess->isActivated ? '1' : '0',
        ];
    }

    /**
     * Legacy pages print the names as they are: one with characters the inputs refuse is stored encoded.
     */
    private function toStored(string $name): string
    {
        return preg_match(ActionAccessName::FORBIDDEN_CHARACTERS_PATTERN, $name) === 1 ? $this->encode($name) : $name;
    }

    /**
     * As legacy stores the name of a new action access.
     */
    private function encode(string $text): string
    {
        return htmlentities($text, \ENT_QUOTES, 'UTF-8');
    }

    private function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }
}
