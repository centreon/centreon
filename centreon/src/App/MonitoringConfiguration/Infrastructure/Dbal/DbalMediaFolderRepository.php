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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaFolderCriteria;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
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
 * Legacy keeps a folder's name in dir_name and its directory in dir_alias, which it usually writes alike.
 *
 * @phpstan-type RowTypeAlias = array{
 *   id: int,
 *   name: string,
 *   comment: string|null,
 *   directory?: string,
 * }
 */
final readonly class DbalMediaFolderRepository extends DbalRepository implements MediaFolderRepository
{
    use DbalCriteriaApplierTrait;
    use MediaQueryTrait;

    /**
     * @param TransformerInterface<RowTypeAlias, MediaFolder> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,

        #[Autowire(service: MediaFolderTransformer::class)]
        private TransformerInterface $transformer,

        private AccessScopeResolver $accessScopes,
    ) {
    }

    public function findAll(MediaFolderCriteria $criteria): \IteratorAggregate&\Countable
    {
        $scope = $criteria->accessScope($this->accessScopes->imageFolders(...), MediaDirectoryId::class);
        if ($scope->allowsNothing()) {
            return $this->emptyResult($criteria, MediaFolder::class);
        }

        $qb = $this->selectFolders();
        if (! $scope->isUnrestricted()) {
            $qb->andWhere($qb->expr()->in('dir.dir_id', $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER)));
        }

        if (($search = $criteria->getSearch()) !== null) {
            $qb->andWhere($qb->expr()->like('dir.dir_name', $qb->createNamedParameter(self::containing($search))));
        }

        if ($criteria->isInUserFoldersOnly()) {
            self::excludeSystemFolders($qb, 'dir');
        }

        // as the images sorted by folder: on the name shown, then the folder
        $qb->orderBy(self::folderNameColumn('dir'))->addOrderBy('dir.dir_id');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            /** @var array<RowTypeAlias> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();

            return $this->createFolders($rows);
        }

        $this->applyPagination($qb, $pagination);
        $count = $this->countMatching($qb, 'COUNT(dir.dir_id)');

        /** @var array<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new InMemoryPaginator(
            items: $this->createFolders($rows),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function findOneInUserFolders(MediaDirectoryId $id, ActingUser $actor): ?MediaFolder
    {
        return $this->findOneInScope($id, $actor, forUpdate: false);
    }

    public function findOneInUserFoldersForUpdate(MediaDirectoryId $id, ActingUser $actor): ?MediaFolder
    {
        return $this->findOneInScope($id, $actor, forUpdate: true);
    }

    public function findOneByName(MediaDirectory $name): ?MediaFolder
    {
        $qb = $this->selectFolders();
        $qb->andWhere($qb->expr()->or(
            $qb->expr()->eq('dir.dir_name', $qb->createNamedParameter($name->value)),
            $qb->expr()->eq('dir.dir_alias', $qb->createNamedParameter($name->value)),
        ))
            ->orderBy('dir.dir_id')
            ->setMaxResults(1);

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();

        return $row === false ? null : $this->transformer->transform($row);
    }

    public function countMedia(Collection $ids): array
    {
        $idValues = array_values(array_map(static fn (MediaDirectoryId $id): int => $id->value, $ids->toArray()));
        if ($idValues === []) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('rel.dir_dir_parent_id AS folder_id', 'COUNT(img.img_id) AS media_count')
            ->from(DbalMediaRepository::DIR_RELATION_TABLE_NAME, 'rel')
            ->innerJoin('rel', DbalMediaRepository::TABLE_NAME, 'img', 'img.img_id = rel.img_img_id')
            ->where($qb->expr()->in('rel.dir_dir_parent_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)))
            ->groupBy('rel.dir_dir_parent_id');
        // the images the listing shows, no more
        self::onlyUsableFileNames($qb, 'img');

        /** @var array<int|string, int|string> $counts */
        $counts = $qb->executeQuery()->fetchAllKeyValue();

        $result = array_fill_keys($idValues, 0);
        foreach ($counts as $folderId => $count) {
            $result[(int) $folderId] = (int) $count;
        }

        return $result;
    }

    public function findUsages(Collection $ids): Collection
    {
        $idValues = array_values(array_map(static fn (MediaDirectoryId $id): int => $id->value, $ids->toArray()));
        $result = array_fill_keys($idValues, new MediaUsage());
        if ($idValues === []) {
            return new Collection([], MediaUsage::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('rel.img_img_id AS media_id', 'rel.dir_dir_parent_id AS folder_id')
            ->from(DbalMediaRepository::DIR_RELATION_TABLE_NAME, 'rel')
            ->where($qb->expr()->in('rel.dir_dir_parent_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)))
            ->andWhere('rel.img_img_id IS NOT NULL');

        // legacy may have linked an image to several of these folders: each of them counts its usage
        $foldersOfMedia = [];
        /** @var array{media_id: int|string, folder_id: int|string} $link */
        foreach ($qb->executeQuery()->iterateAssociative() as $link) {
            $foldersOfMedia[(int) $link['media_id']][] = (int) $link['folder_id'];
        }

        foreach ($this->countUsages($this->connection, array_keys($foldersOfMedia)) as $mediaId => $usage) {
            foreach ($foldersOfMedia[$mediaId] as $folderId) {
                $result[$folderId] = $result[$folderId]->add($usage);
            }
        }

        return new Collection($result, MediaUsage::class);
    }

    public function lock(MediaDirectoryId $id): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('dir.dir_id')
            ->from(DbalMediaRepository::DIR_TABLE_NAME, 'dir')
            ->where($qb->expr()->eq('dir.dir_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->forUpdate();

        $qb->executeQuery()->fetchOne();
    }

    public function lockAll(): void
    {
        // a locking read over the whole table also locks the gap after its last row, so no folder is created meanwhile
        $this->connection->createQueryBuilder()
            ->select('dir.dir_id')
            ->from(DbalMediaRepository::DIR_TABLE_NAME, 'dir')
            ->forUpdate()
            ->executeQuery()
            ->fetchFirstColumn();
    }

    public function existsByName(MediaDirectory $name, ?MediaDirectoryId $except = null): bool
    {
        // every row, legacy folders that cannot be shown included
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(DbalMediaRepository::DIR_TABLE_NAME, 'dir')
            ->where($qb->expr()->or(
                $qb->expr()->eq('dir.dir_name', $qb->createNamedParameter($name->value)),
                $qb->expr()->eq('dir.dir_alias', $qb->createNamedParameter($name->value)),
            ));
        if ($except instanceof MediaDirectoryId) {
            $qb->andWhere($qb->expr()->neq('dir.dir_id', $qb->createNamedParameter($except->value, ParameterType::INTEGER)));
        }
        $qb->setMaxResults(1)
            // sees a folder committed after the transaction first read, which a plain read would miss
            ->forUpdate();

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function existsAnotherInDirectory(MediaFolder $folder): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(DbalMediaRepository::DIR_TABLE_NAME, 'dir')
            ->where($qb->expr()->neq('dir.dir_id', $qb->createNamedParameter($folder->id()->value, ParameterType::INTEGER)))
            // binary comparison: the file system tells "Logos" from "logos"
            ->andWhere('CAST(' . self::directoryColumn('dir') . ' AS BINARY) = CAST(' . $qb->createNamedParameter($folder->directory->value) . ' AS BINARY)')
            ->setMaxResults(1);

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function add(MediaFolder $folder): void
    {
        $this->connection->insert(DbalMediaRepository::DIR_TABLE_NAME, [
            'dir_name' => $folder->name->value,
            'dir_alias' => $folder->directory->value,
            'dir_comment' => $folder->comment,
        ]);

        $this->setId($folder, new MediaDirectoryId((int) $this->connection->lastInsertId()));
    }

    public function update(MediaFolder $folder): void
    {
        $this->connection->update(
            DbalMediaRepository::DIR_TABLE_NAME,
            ['dir_name' => $folder->name->value, 'dir_alias' => $folder->directory->value, 'dir_comment' => $folder->comment],
            ['dir_id' => $folder->id()->value],
        );
    }

    public function delete(MediaDirectoryId $id): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('rel.img_img_id')
            ->from(DbalMediaRepository::DIR_RELATION_TABLE_NAME, 'rel')
            ->where($qb->expr()->eq('rel.dir_dir_parent_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->andWhere('rel.img_img_id IS NOT NULL')
            // under the folder lock, as the last committed rows: an image moved in meanwhile goes too
            ->forUpdate();

        /** @var list<int|string> $mediaIds */
        $mediaIds = $qb->executeQuery()->fetchFirstColumn();

        $this->connection->delete(DbalMediaRepository::DIR_RELATION_TABLE_NAME, ['dir_dir_parent_id' => $id->value]);
        // an image legacy also linked to another folder stays there
        self::deleteUnlinkedMedia($this->connection, array_map(intval(...), $mediaIds));

        // the image folder access rules on it go with it (ON DELETE CASCADE)
        $this->connection->delete(DbalMediaRepository::DIR_TABLE_NAME, ['dir_id' => $id->value]);
    }

    private function findOneInScope(MediaDirectoryId $id, ActingUser $actor, bool $forUpdate): ?MediaFolder
    {
        if (! $this->accessScopes->imageFolders($actor)->allows($id)) {
            return null;
        }

        $qb = $this->selectFolders();
        $qb->andWhere($qb->expr()->eq('dir.dir_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)));
        self::excludeSystemFolders($qb, 'dir');
        if ($forUpdate) {
            // a locking read sees the last committed row, whatever the transaction read before
            $qb->forUpdate();
        }

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();

        return $row === false ? null : $this->transformer->transform($row);
    }

    /**
     * The folders that can be built: a directory a folder may have, and a name that falls back to it.
     */
    private function selectFolders(): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder()
            ->select('dir.dir_id AS id', self::folderNameColumn('dir') . ' AS name', 'dir.dir_comment AS comment', self::directoryColumn('dir') . ' AS directory')
            ->from(DbalMediaRepository::DIR_TABLE_NAME, 'dir');
        self::onlyValidDirectories($qb, 'dir');

        return $qb;
    }

    /**
     * @param array<RowTypeAlias> $rows
     *
     * @return Collection<MediaFolder>
     */
    private function createFolders(array $rows): Collection
    {
        return new Collection(
            array_map(fn (array $row): MediaFolder => $this->transformer->transform($row), $rows),
            MediaFolder::class,
        );
    }
}
