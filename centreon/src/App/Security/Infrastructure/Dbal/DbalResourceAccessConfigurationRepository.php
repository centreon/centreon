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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Exception\ResourceAccessNotFoundException;
use App\Security\Domain\Repository\Criteria\ResourceAccessCriteria;
use App\Security\Domain\Repository\ResourceAccessConfigurationRepository;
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
 *   acl_res_id: int|string,
 *   acl_res_name: string,
 *   acl_res_alias: string|null,
 *   acl_res_activate: string|null,
 *   acl_res_comment: string|null,
 *   access_group_ids: list<int>,
 *   target_ids: array<string, list<int>>,
 *   includes_all: array<string, bool>,
 * }
 */
final readonly class DbalResourceAccessConfigurationRepository extends DbalRepository implements ResourceAccessConfigurationRepository
{
    use DbalCriteriaApplierTrait;
    private const TABLE_NAME = 'acl_resources';
    private const GROUP_TABLE_NAME = 'acl_res_group_relations';
    private const INSERT_BATCH_SIZE = 500;

    /** Has the `centAcl` cron compute what it opens on its next run. */
    private const TO_COMPUTE = ['changed' => '1'];

    /**
     * @param TransformerInterface<RowTypeAlias, ResourceAccess> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: ResourceAccessTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function findAll(ResourceAccessCriteria $criteria): \IteratorAggregate&\Countable
    {
        $qb = $this->selectResourceAccesses();

        if (($search = $criteria->getSearch()) !== null) {
            $value = $qb->createNamedParameter($this->containing($search));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('m.acl_res_name', $value),
                $qb->expr()->like('m.acl_res_name', $qb->createNamedParameter($this->containing($this->encode($search)))),
                $qb->expr()->like('m.acl_res_alias', $value),
                $qb->expr()->like('m.acl_res_alias', $qb->createNamedParameter($this->containing($this->encode($search)))),
            ));
        }

        if (($isActivated = $criteria->getActivated()) !== null) {
            // The column is nullable: a resource access without a status is a disabled one.
            $qb->andWhere(sprintf("COALESCE(m.acl_res_activate, '0') %s '1'", $isActivated ? '=' : '!='));
        }

        $this->applySort($qb, 'm', $criteria);
        // what makes the page order deterministic between two equal sort keys
        $qb->addOrderBy('m.acl_res_id', 'ASC');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            return $this->createResourceAccesses($qb, withTargetIds: false);
        }

        $this->applyPagination($qb, $pagination);

        return new InMemoryPaginator(
            items: $this->createResourceAccesses($qb, withTargetIds: false),
            totalItems: $this->countMatching($qb, 'COUNT(m.acl_res_id)'),
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function getById(ResourceAccessId $id): ResourceAccess
    {
        foreach ($this->findByIds(new Collection([$id], ResourceAccessId::class)) as $resourceAccess) {
            return $resourceAccess;
        }

        throw new ResourceAccessNotFoundException($id->value);
    }

    public function findByIds(Collection $ids): Collection
    {
        $idValues = array_map(static fn (ResourceAccessId $id): int => $id->value, $ids->toArray());
        $qb = $this->selectResourceAccesses();
        $qb->andWhere($qb->expr()->in('m.acl_res_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        return $this->createResourceAccesses($qb);
    }

    public function isNameUsed(ResourceAccessName $name, ?ResourceAccessId $excludingId = null): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'm')
            ->where($qb->expr()->in(
                'm.acl_res_name',
                $qb->createNamedParameter([$name->value, $this->encode($name->value)], ArrayParameterType::STRING),
            ))
            ->setMaxResults(1);

        if ($excludingId instanceof ResourceAccessId) {
            $qb->andWhere($qb->expr()->neq('m.acl_res_id', $qb->createNamedParameter($excludingId->value, ParameterType::INTEGER)));
        }

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function canStoreName(ResourceAccessName $name): bool
    {
        return mb_strlen($this->toStored($name->value)) <= ResourceAccessName::MAX_LENGTH;
    }

    public function add(ResourceAccess $resourceAccess): void
    {
        $this->insertResourceAccess($resourceAccess);
        $this->insertAccessGroups($resourceAccess->id(), $resourceAccess->accessGroupIds);
        foreach (ResourceAccessTargetTypeEnum::cases() as $type) {
            $this->insertTargets($resourceAccess->id(), $type, $resourceAccess->targets->of($type));
        }
        $this->addSystemImageFolders($resourceAccess->id());
    }

    public function addCopy(ResourceAccess $copy, ResourceAccessId $originalId): void
    {
        $this->insertResourceAccess($copy);
        $this->connection->executeStatement(
            <<<'SQL'
                UPDATE acl_resources copy
                INNER JOIN acl_resources original ON original.acl_res_id = :originalId
                SET copy.acl_res_alias = original.acl_res_alias
                WHERE copy.acl_res_id = :copyId
                SQL,
            ['copyId' => $copy->id()->value, 'originalId' => $originalId->value],
            ['copyId' => ParameterType::INTEGER, 'originalId' => ParameterType::INTEGER],
        );

        $links = [self::GROUP_TABLE_NAME => 'acl_group_id'];
        foreach (ResourceAccessTargetTypeEnum::cases() as $type) {
            $table = ResourceAccessTargetTable::of($type);
            $links[$table->name] = $table->idColumn;
        }

        foreach ($links as $table => $column) {
            $this->connection->executeStatement(
                <<<SQL
                    INSERT INTO {$table} (acl_res_id, {$column})
                    SELECT DISTINCT :copyId, l.{$column}
                    FROM {$table} l
                    WHERE l.acl_res_id = :originalId
                    SQL,
                ['copyId' => $copy->id()->value, 'originalId' => $originalId->value],
                ['copyId' => ParameterType::INTEGER, 'originalId' => ParameterType::INTEGER],
            );
        }
    }

    public function update(ResourceAccess $resourceAccess, ResourceAccess $previous): void
    {
        $id = $resourceAccess->id();

        // Only what changed: a concurrent change of another property is not undone, the links left out of the reads stay.
        $changes = array_diff_assoc($this->columns($resourceAccess), $this->columns($previous));
        $this->connection->update(self::TABLE_NAME, [...$changes, ...self::TO_COMPUTE], ['acl_res_id' => $id->value]);

        $this->deleteLinks(self::GROUP_TABLE_NAME, 'acl_group_id', $id, array_diff($previous->accessGroupIds, $resourceAccess->accessGroupIds));
        $this->insertAccessGroups($id, array_diff($resourceAccess->accessGroupIds, $previous->accessGroupIds));

        foreach (ResourceAccessTargetTypeEnum::cases() as $type) {
            $this->updateTargets($id, $type, $resourceAccess->targets, $previous->targets);
        }
        $this->addSystemImageFolders($id);
    }

    public function delete(ResourceAccessId $id): void
    {
        // The links and the targets go with it through their foreign key.
        $this->connection->delete(self::TABLE_NAME, ['acl_res_id' => $id->value]);
    }

    public function refreshMemberAccesses(ResourceAccessId $id): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                UPDATE acl_groups
                SET acl_group_changed = '1'
                WHERE acl_group_id IN (SELECT l.acl_group_id FROM acl_res_group_relations l WHERE l.acl_res_id = :id)
                SQL,
            ['id' => $id->value],
            ['id' => ParameterType::INTEGER],
        );

        $qb = $this->connection->createQueryBuilder();
        $qb->update('session')
            ->set('update_acl', "'1'")
            ->where($qb->expr()->or(
                'user_id IN (
                    SELECT gc.contact_contact_id
                    FROM acl_group_contacts_relations gc
                    INNER JOIN acl_res_group_relations gt
                        ON gt.acl_group_id = gc.acl_group_id
                    WHERE gt.acl_res_id = :id
                )',
                'user_id IN (
                    SELECT cgc.contact_contact_id
                    FROM contactgroup_contact_relation cgc
                    INNER JOIN acl_group_contactgroups_relations gcg
                        ON gcg.cg_cg_id = cgc.contactgroup_cg_id
                    INNER JOIN acl_res_group_relations gt
                        ON gt.acl_group_id = gcg.acl_group_id
                    WHERE gt.acl_res_id = :id
                )',
            ))
            ->setParameter('id', $id->value, ParameterType::INTEGER)
            ->executeStatement();
    }

    /**
     * Leaves out the rows without a name: one malformed row must not fail a whole listing.
     */
    private function selectResourceAccesses(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select(
                'm.acl_res_id',
                'm.acl_res_name',
                'm.acl_res_alias',
                'm.acl_res_comment',
                'm.acl_res_activate',
                'm.all_hosts',
                'm.all_hostgroups',
                'm.all_servicegroups',
                'm.all_image_folders',
            )
            ->from(self::TABLE_NAME, 'm')
            ->where("m.locked = 0 AND m.cloud_specific = 0 AND m.acl_res_name IS NOT NULL AND m.acl_res_name != ''");
    }

    /**
     * @return Collection<ResourceAccess>
     */
    private function createResourceAccesses(QueryBuilder $qb, bool $withTargetIds = true): Collection
    {
        /** @var list<array{acl_res_id: int|string, acl_res_name: string, acl_res_alias: string|null, acl_res_comment: string|null, acl_res_activate: string|null, all_hosts: string|null, all_hostgroups: string|null, all_servicegroups: string|null, all_image_folders: int|string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();
        $ids = array_map(static fn (array $row): int => (int) $row['acl_res_id'], $rows);
        $accessGroupIds = $this->findAccessGroupIds($ids);
        $targetIds = $withTargetIds ? $this->findTargetIds($ids) : [];

        return new Collection(
            array_map(
                fn (array $row): ResourceAccess => $this->transformer->transform([
                    ...$row,
                    'access_group_ids' => $accessGroupIds[(int) $row['acl_res_id']] ?? [],
                    'target_ids' => $targetIds[(int) $row['acl_res_id']] ?? [],
                    'includes_all' => [
                        ResourceAccessTargetTypeEnum::Host->value => $row['all_hosts'] === '1',
                        ResourceAccessTargetTypeEnum::HostGroup->value => $row['all_hostgroups'] === '1',
                        ResourceAccessTargetTypeEnum::ServiceGroup->value => $row['all_servicegroups'] === '1',
                        ResourceAccessTargetTypeEnum::ImageFolder->value => (int) $row['all_image_folders'] === 1,
                    ],
                ]),
                $rows,
            ),
            ResourceAccess::class,
        );
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<int>> by resource access id
     */
    private function findAccessGroupIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('l.acl_res_id', 'l.acl_group_id')
            ->from(self::GROUP_TABLE_NAME, 'l')
            ->innerJoin('l', 'acl_groups', 'g', 'g.acl_group_id = l.acl_group_id AND g.cloud_specific = 0')
            ->where($qb->expr()->in('l.acl_res_id', $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)));

        /** @var list<array{acl_res_id: int|string, acl_group_id: int|string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $groupIds = [];
        foreach ($rows as $row) {
            $groupIds[(int) $row['acl_res_id']][] = (int) $row['acl_group_id'];
        }

        return $groupIds;
    }

    /**
     * The targets of a type included as a whole are left out: the `centAcl` cron lists them all, which can be a lot.
     *
     * @param list<int> $ids
     *
     * @return array<int, array<string, list<int>>> by resource access id, then by the value of the type
     */
    private function findTargetIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $targetIds = [];
        foreach (ResourceAccessTargetTypeEnum::cases() as $type) {
            $table = ResourceAccessTargetTable::of($type);
            $qb = $this->connection->createQueryBuilder();
            $qb->select('l.acl_res_id', "l.{$table->idColumn} AS target_id")
                ->from($table->name, 'l')
                ->innerJoin('l', $table->targetTable, 't', "t.{$table->targetIdColumn} = l.{$table->idColumn}")
                ->where($qb->expr()->in('l.acl_res_id', $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)))
                ->andWhere($table->condition);
            if ($table->includesAllColumn !== null) {
                $qb->innerJoin('l', self::TABLE_NAME, 'm', 'm.acl_res_id = l.acl_res_id')
                    ->andWhere("COALESCE(m.{$table->includesAllColumn}, '0') != '1'");
            }

            /** @var list<array{acl_res_id: int|string, target_id: int|string}> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();
            foreach ($rows as $row) {
                $targetIds[(int) $row['acl_res_id']][$type->value][] = (int) $row['target_id'];
            }
        }

        return $targetIds;
    }

    private function insertResourceAccess(ResourceAccess $resourceAccess): void
    {
        $this->connection->insert(self::TABLE_NAME, [...$this->columns($resourceAccess), ...self::TO_COMPUTE]);

        $this->setId($resourceAccess, new ResourceAccessId((int) $this->connection->lastInsertId()));
    }

    /**
     * @param array<int> $groupIds
     */
    private function insertAccessGroups(ResourceAccessId $id, array $groupIds): void
    {
        foreach ($groupIds as $groupId) {
            $this->connection->insert(self::GROUP_TABLE_NAME, ['acl_res_id' => $id->value, 'acl_group_id' => $groupId]);
        }
    }

    /**
     * Only what changed, but when all the targets of the type were included: the cron listed them, they are cleared.
     */
    private function updateTargets(ResourceAccessId $id, ResourceAccessTargetTypeEnum $type, ResourceAccessTargets $targets, ResourceAccessTargets $previous): void
    {
        if ($targets->includesAll($type)) {
            // What is listed stays open until the cron adds the others.
            return;
        }

        $table = ResourceAccessTargetTable::of($type);
        if ($previous->includesAll($type)) {
            $this->connection->delete($table->name, ['acl_res_id' => $id->value]);
        } else {
            $this->deleteLinks($table->name, $table->idColumn, $id, array_diff($previous->of($type), $targets->of($type)));
        }

        $this->insertTargets($id, $type, array_diff($targets->of($type), $previous->of($type)));
    }

    /**
     * @param array<int> $targetIds
     */
    private function insertTargets(ResourceAccessId $id, ResourceAccessTargetTypeEnum $type, array $targetIds): void
    {
        $table = ResourceAccessTargetTable::of($type);
        foreach (array_chunk($targetIds, self::INSERT_BATCH_SIZE) as $batch) {
            $values = implode(', ', array_map(static fn (int $targetId): string => "({$id->value}, {$targetId})", $batch));
            $this->connection->executeStatement("INSERT INTO {$table->name} (acl_res_id, {$table->idColumn}) VALUES {$values}");
        }
    }

    /**
     * As legacy does: the folders of the system are always linked, though the form does not show them.
     */
    private function addSystemImageFolders(ResourceAccessId $id): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO acl_resources_image_folder_relations (acl_res_id, dir_id)
                SELECT :id, d.dir_id
                FROM view_img_dir d
                WHERE d.dir_name IN (:systemNames)
                    AND d.dir_id NOT IN (
                        SELECT l.dir_id
                        FROM acl_resources_image_folder_relations l
                        WHERE l.acl_res_id = :id AND l.dir_id IS NOT NULL
                    )
                SQL,
            ['id' => $id->value, 'systemNames' => MediaDirectory::SYSTEM_NAMES],
            ['id' => ParameterType::INTEGER, 'systemNames' => ArrayParameterType::STRING],
        );
    }

    /**
     * @param array<int> $targetIds
     */
    private function deleteLinks(string $table, string $column, ResourceAccessId $id, array $targetIds): void
    {
        if ($targetIds === []) {
            return;
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->delete($table)
            ->where($qb->expr()->eq('acl_res_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->andWhere($qb->expr()->in($column, $qb->createNamedParameter(array_values($targetIds), ArrayParameterType::INTEGER)))
            ->executeStatement();
    }

    /**
     * @return array<string, string>
     */
    private function columns(ResourceAccess $resourceAccess): array
    {
        $targets = $resourceAccess->targets;

        return [
            'acl_res_name' => $this->toStored($resourceAccess->name->value),
            'acl_res_alias' => $resourceAccess->description,
            'acl_res_comment' => $resourceAccess->comment,
            'acl_res_activate' => $resourceAccess->isActivated ? '1' : '0',
            'all_hosts' => $targets->includesAll(ResourceAccessTargetTypeEnum::Host) ? '1' : '0',
            'all_hostgroups' => $targets->includesAll(ResourceAccessTargetTypeEnum::HostGroup) ? '1' : '0',
            'all_servicegroups' => $targets->includesAll(ResourceAccessTargetTypeEnum::ServiceGroup) ? '1' : '0',
            'all_image_folders' => $targets->includesAll(ResourceAccessTargetTypeEnum::ImageFolder) ? '1' : '0',
        ];
    }

    /**
     * Legacy pages print the names as they are: one with characters the inputs refuse is stored encoded.
     */
    private function toStored(string $name): string
    {
        return preg_match(ResourceAccessName::FORBIDDEN_CHARACTERS_PATTERN, $name) === 1 ? $this->encode($name) : $name;
    }

    /**
     * As older versions stored the name.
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
