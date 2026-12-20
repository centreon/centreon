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

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaCriteria;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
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
 *   id: int,
 *   name: string,
 *   comment: string|null,
 *   directory_id: int,
 *   directory: string,
 *   folder_name?: string,
 * }
 */
final readonly class DbalMediaRepository extends DbalRepository implements MediaRepository
{
    use DbalCriteriaApplierTrait;
    use MediaQueryTrait;
    public const TABLE_NAME = 'view_img';
    public const DIR_RELATION_TABLE_NAME = 'view_img_dir_relation';
    public const DIR_TABLE_NAME = 'view_img_dir';

    /**
     * @param TransformerInterface<RowTypeAlias, Media> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,

        #[Autowire(service: MediaTransformer::class)]
        private TransformerInterface $transformer,

        private AccessScopeResolver $accessScopes,
    ) {
    }

    public function existsOne(MediaId $id): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'img')
            ->innerJoin('img', self::DIR_RELATION_TABLE_NAME, 'rel', 'rel.img_img_id = img.img_id')
            ->innerJoin('rel', self::DIR_TABLE_NAME, 'dir', 'dir.dir_id = rel.dir_dir_parent_id')
            ->where($qb->expr()->eq('img.img_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->setMaxResults(1);

        return (bool) $qb->executeQuery()->fetchOne();
    }

    public function findAll(MediaCriteria $criteria): \IteratorAggregate&\Countable
    {
        $scope = $criteria->accessScope($this->accessScopes->imageFolders(...), MediaDirectoryId::class);
        if ($scope->allowsNothing()) {
            return $this->emptyResult($criteria, Media::class);
        }

        $qb = $criteria->isForImageManagement() ? $this->selectMedia() : $this->selectLinkedMedia();

        if (! $scope->isUnrestricted()) {
            $qb->andWhere($qb->expr()->in(
                'dir.dir_id',
                $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER)
            ));
        }

        $this->filterByCriteria($qb, $criteria);
        $this->sort($qb, $criteria);

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            /** @var array<RowTypeAlias> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();

            return $this->createMedias($rows);
        }

        $this->applyPagination($qb, $pagination);

        // total across all pages: countMatching clones $qb and strips its sort/pagination,
        // so it is unaffected by the pagination applied above.
        $count = $this->countMatching($qb, 'COUNT(img.img_id)');

        /** @var array<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new InMemoryPaginator(
            items: $this->createMedias($rows),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function findByIds(Collection $ids): Collection
    {
        $idValues = array_map(static fn (MediaId $id): int => $id->value, $ids->toArray());
        if ($idValues === []) {
            return new Collection([], Media::class);
        }

        $qb = $this->selectLinkedMedia();
        $qb->andWhere($qb->expr()->in('img.img_id', $qb->createNamedParameter(array_values($idValues), ArrayParameterType::INTEGER)));

        /** @var array<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $medias = [];
        foreach ($rows as $row) {
            $medias[(int) $row['id']] = $this->transformer->transform($row);
        }

        return new Collection($medias, Media::class);
    }

    public function findOneInUserFolders(MediaId $id, ActingUser $actor): ?Media
    {
        return $this->findOneInScope($id, $actor, forUpdate: false);
    }

    public function findOneInUserFoldersForUpdate(MediaId $id, ActingUser $actor): ?Media
    {
        return $this->findOneInScope($id, $actor, forUpdate: true);
    }

    public function findFolderIdsOf(MediaId $id): Collection
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('DISTINCT rel.dir_dir_parent_id')
            ->from(self::DIR_RELATION_TABLE_NAME, 'rel')
            ->where($qb->expr()->eq('rel.img_img_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->andWhere('rel.dir_dir_parent_id IS NOT NULL')
            ->orderBy('rel.dir_dir_parent_id');

        /** @var list<int|string> $folderIds */
        $folderIds = $qb->executeQuery()->fetchFirstColumn();

        return new Collection(
            array_map(static fn (int|string $folderId): MediaDirectoryId => new MediaDirectoryId((int) $folderId), $folderIds),
            MediaDirectoryId::class,
        );
    }

    public function findOneByName(MediaDirectoryId $folderId, MediaName $name): ?Media
    {
        $qb = $this->selectMedia();
        $qb->andWhere($qb->expr()->eq('dir.dir_id', $qb->createNamedParameter($folderId->value, ParameterType::INTEGER)))
            // Binary comparison: the file system tells "Logo.png" from "logo.png", the column collation does not.
            ->andWhere('CAST(img.img_path AS BINARY) = CAST(' . $qb->createNamedParameter($name->value) . ' AS BINARY)')
            ->orderBy('img.img_id')
            ->setMaxResults(1)
            // a locking read sees the last committed rows, whatever the transaction read before
            ->forUpdate();

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();

        return $row === false ? null : $this->transformer->transform($row);
    }

    public function findUsages(Collection $ids): Collection
    {
        $idValues = array_values(array_map(static fn (MediaId $id): int => $id->value, $ids->toArray()));
        $usages = $this->countUsages($this->connection, $idValues);

        $result = [];
        foreach ($idValues as $idValue) {
            $result[$idValue] = $usages[$idValue] ?? new MediaUsage();
        }

        return new Collection($result, MediaUsage::class);
    }

    public function add(Media $media): void
    {
        $this->connection->insert(self::TABLE_NAME, [
            'img_name' => $media->name->baseName(),
            'img_path' => $media->name->value,
            'img_comment' => $media->comment,
        ]);
        $id = (int) $this->connection->lastInsertId();

        $this->connection->insert(self::DIR_RELATION_TABLE_NAME, [
            'dir_dir_parent_id' => $media->directoryId->value,
            'img_img_id' => $id,
        ]);

        $this->setId($media, new MediaId($id));
    }

    public function update(Media $media, MediaDirectoryId $fromFolderId): void
    {
        $id = $media->id()->value;
        $qb = $this->connection->createQueryBuilder();
        $path = $qb->createNamedParameter($media->name->value);
        $qb->update(self::TABLE_NAME)
            // a name legacy let differ from the file ("Company logo") is kept unless the file is renamed; set before
            // img_path, as MySQL assigns from left to right, so that it compares the former file name
            ->set('img_name', 'CASE WHEN CAST(img_path AS BINARY) = CAST(' . $path . ' AS BINARY) THEN img_name ELSE ' . $qb->createNamedParameter($media->name->baseName()) . ' END')
            ->set('img_path', $path)
            ->set('img_comment', $qb->createNamedParameter($media->comment))
            ->where($qb->expr()->eq('img_id', $qb->createNamedParameter($id, ParameterType::INTEGER)))
            ->executeStatement();
        if ($media->directoryId->value !== $fromFolderId->value) {
            // only the link it was read through: the other folders legacy linked it to keep theirs
            $this->connection->update(
                self::DIR_RELATION_TABLE_NAME,
                ['dir_dir_parent_id' => $media->directoryId->value],
                ['img_img_id' => $id, 'dir_dir_parent_id' => $fromFolderId->value],
            );
        }
    }

    public function delete(MediaId $id, MediaDirectoryId $folderId): void
    {
        $this->connection->delete(self::DIR_RELATION_TABLE_NAME, ['img_img_id' => $id->value, 'dir_dir_parent_id' => $folderId->value]);
        self::deleteUnlinkedMedia($this->connection, [$id->value]);
    }

    public function deleteDanglingFolderLinks(): int
    {
        // MySQL refuses a subquery on the table being deleted from, so the dangling links are listed first.
        $qb = $this->connection->createQueryBuilder();
        $qb->select('rel.vidr_id')
            ->from(self::DIR_RELATION_TABLE_NAME, 'rel')
            ->leftJoin('rel', self::TABLE_NAME, 'img', 'img.img_id = rel.img_img_id')
            ->leftJoin('rel', self::DIR_TABLE_NAME, 'dir', 'dir.dir_id = rel.dir_dir_parent_id')
            ->where('img.img_id IS NULL OR dir.dir_id IS NULL');

        /** @var list<int|string> $ids */
        $ids = $qb->executeQuery()->fetchFirstColumn();
        if ($ids === []) {
            return 0;
        }

        $delete = $this->connection->createQueryBuilder();
        $delete->delete(self::DIR_RELATION_TABLE_NAME)
            ->where($delete->expr()->in('vidr_id', ':ids'))
            ->setParameter('ids', array_map(intval(...), $ids), ArrayParameterType::INTEGER);

        return (int) $delete->executeStatement();
    }

    private function findOneInScope(MediaId $id, ActingUser $actor, bool $forUpdate): ?Media
    {
        $scope = $this->accessScopes->imageFolders($actor);
        if ($scope->allowsNothing()) {
            return null;
        }

        $qb = $this->selectMedia();
        $qb->andWhere($qb->expr()->eq('img.img_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)));
        if (! $scope->isUnrestricted()) {
            $qb->andWhere($qb->expr()->in('dir.dir_id', $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER)));
        }
        self::excludeSystemFolders($qb, 'dir');
        // an image legacy linked to several folders: its oldest link the actor may reach
        $qb->orderBy('rel.vidr_id')->setMaxResults(1);
        if ($forUpdate) {
            // a locking read sees the last committed rows, whatever the transaction read before
            $qb->forUpdate();
        }

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();

        return $row === false ? null : $this->transformer->transform($row);
    }

    /**
     * The media the image management works on: a file name kept as stored, in a folder whose directory a folder may
     * have now, read with the directory legacy serves its files from and the name its folder is shown under.
     */
    private function selectMedia(): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder()
            ->select(
                'img.img_id AS id',
                'img.img_path AS name',
                'img.img_comment AS comment',
                'dir.dir_id AS directory_id',
                self::directoryColumn('dir') . ' AS directory',
                self::folderNameColumn('dir') . ' AS folder_name',
            )
            ->from(self::TABLE_NAME, 'img')
            ->innerJoin('img', self::DIR_RELATION_TABLE_NAME, 'rel', 'rel.img_img_id = img.img_id')
            ->innerJoin('rel', self::DIR_TABLE_NAME, 'dir', 'dir.dir_id = rel.dir_dir_parent_id');
        self::onlyUsableFileNames($qb, 'img');
        self::onlyValidDirectories($qb, 'dir');

        return $qb;
    }

    /**
     * Every media linked to a folder, for the icon lookups and selectors: from the directory legacy serves its files
     * from, under its stored name trimmed. Legacy let a folder be named so that the image management leaves it out
     * ("cisco.v2"), and a name hold surrounding spaces: what references such a media keeps its image. Only a blank
     * name, which names no file, is left out.
     */
    private function selectLinkedMedia(): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder()
            ->select(
                'img.img_id AS id',
                'img.img_path AS name',
                'img.img_comment AS comment',
                'dir.dir_id AS directory_id',
                self::directoryColumn('dir') . ' AS directory',
            )
            ->from(self::TABLE_NAME, 'img')
            ->innerJoin('img', self::DIR_RELATION_TABLE_NAME, 'rel', 'rel.img_img_id = img.img_id')
            ->innerJoin('rel', self::DIR_TABLE_NAME, 'dir', 'dir.dir_id = rel.dir_dir_parent_id');
        self::onlyNamedFiles($qb, 'img');

        return $qb;
    }

    private function filterByCriteria(QueryBuilder $qb, MediaCriteria $criteria): void
    {
        if (($name = $criteria->getName()) !== null) {
            $qb->andWhere($qb->expr()->like('img.img_path', $qb->createNamedParameter('%' . $name . '%')));
        }

        if (($search = $criteria->getSearch()) !== null) {
            $pattern = $qb->createNamedParameter(self::containing($search));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('img.img_path', $pattern),
                $qb->expr()->like('dir.dir_name', $pattern),
            ));
        }

        if (($folderId = $criteria->getFolderId()) instanceof MediaDirectoryId) {
            $qb->andWhere($qb->expr()->eq('dir.dir_id', $qb->createNamedParameter($folderId->value, ParameterType::INTEGER)));
        }

        if ($criteria->isInUserFoldersOnly()) {
            self::excludeSystemFolders($qb, 'dir');
        }
    }

    private function sort(QueryBuilder $qb, MediaCriteria $criteria): void
    {
        $mapping = $criteria->getFieldMapping();
        foreach ($criteria->getSort() as $field => $direction) {
            if ($field === 'folder') {
                // on the name shown, then the folder, so that two folders shown alike never interleave their images
                $qb->addOrderBy(self::folderNameColumn('dir'), $direction->value)->addOrderBy('dir.dir_id', $direction->value);
                self::bindDirectoryPattern($qb);
            } elseif (isset($mapping[$field])) {
                $qb->addOrderBy($mapping[$field], $direction->value);
            }
        }

        // alphabetical order for a name-based selector, as legacy does, then deterministic pagination
        $qb->addOrderBy('img.img_path')->addOrderBy('img.img_id');
    }

    /**
     * @param array<RowTypeAlias> $rows
     *
     * @return Collection<Media>
     */
    private function createMedias(array $rows): Collection
    {
        return new Collection(
            array_map(
                fn (array $row): Media => $this->transformer->transform($row),
                $rows
            ),
            Media::class
        );
    }
}
