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
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsageKindEnum;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Query\UnionType;

/**
 * The queries shared by the media and the image folder repositories.
 */
trait MediaQueryTrait
{
    /**
     * Counts what references the media, in one query over every referencing column. Host categories and
     * severities share a table, as do service categories and severities: a severity is a category with a level.
     *
     * @param list<int> $mediaIds
     *
     * @return array<int, MediaUsage> indexed by media id, only for the referenced media
     */
    private function countUsages(Connection $connection, array $mediaIds): array
    {
        if ($mediaIds === []) {
            return [];
        }

        $sources = [
            [MediaUsageKindEnum::HostIcon, 'extended_host_information', 'ehi_icon_image', null],
            [MediaUsageKindEnum::HostStatusMapImage, 'extended_host_information', 'ehi_statusmap_image', null],
            [MediaUsageKindEnum::HostVrmlImage, 'extended_host_information', 'ehi_vrml_image', null],
            [MediaUsageKindEnum::ServiceIcon, 'extended_service_information', 'esi_icon_image', null],
            [MediaUsageKindEnum::HostGroupIcon, 'hostgroup', 'hg_icon_image', null],
            [MediaUsageKindEnum::HostCategoryIcon, 'hostcategories', 'icon_id', 'level IS NULL'],
            [MediaUsageKindEnum::HostSeverityIcon, 'hostcategories', 'icon_id', 'level IS NOT NULL'],
            [MediaUsageKindEnum::ServiceCategoryIcon, 'service_categories', 'icon_id', 'level IS NULL'],
            [MediaUsageKindEnum::ServiceSeverityIcon, 'service_categories', 'icon_id', 'level IS NOT NULL'],
            [MediaUsageKindEnum::DashboardThumbnail, 'dashboard_thumbnail_relation', 'img_id', null],
        ];

        $union = $connection->createQueryBuilder();
        foreach ($sources as $index => [$kind, $table, $column, $condition]) {
            $part = $connection->createQueryBuilder()
                ->select("{$column} AS media_id", ":kind{$index} AS kind", 'COUNT(*) AS references_count')
                ->from($table)
                ->where("{$column} IN (:mediaIds)")
                ->groupBy($column);
            if ($condition !== null) {
                $part->andWhere($condition);
            }

            $union->setParameter("kind{$index}", $kind->value);
            $index === 0 ? $union->union($part) : $union->addUnion($part, UnionType::ALL);
        }
        $union->setParameter('mediaIds', $mediaIds, ArrayParameterType::INTEGER);

        /** @var list<array{media_id: int|string, kind: string, references_count: int|string}> $rows */
        $rows = $union->executeQuery()->fetchAllAssociative();

        $counts = [];
        foreach ($rows as $row) {
            $kind = MediaUsageKindEnum::from($row['kind']);
            $counts[(int) $row['media_id']][$kind->value] = (int) $row['references_count'];
        }

        $usages = [];
        foreach ($counts as $mediaId => $countsByKind) {
            $usages[$mediaId] = new MediaUsage($countsByKind);
        }

        return $usages;
    }

    /**
     * Deletes those of the media that no folder links any more.
     *
     * @param list<int> $ids
     */
    private static function deleteUnlinkedMedia(Connection $connection, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $qb = $connection->createQueryBuilder();
        $qb->select('DISTINCT rel.img_img_id')
            ->from(DbalMediaRepository::DIR_RELATION_TABLE_NAME, 'rel')
            ->where($qb->expr()->in('rel.img_img_id', $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)));
        /** @var list<int|string> $linkedIds */
        $linkedIds = $qb->executeQuery()->fetchFirstColumn();
        $linked = array_map(intval(...), $linkedIds);
        $unlinked = array_values(array_diff($ids, $linked));
        if ($unlinked === []) {
            return;
        }

        $delete = $connection->createQueryBuilder();
        $delete->delete(DbalMediaRepository::TABLE_NAME)
            ->where($delete->expr()->in('img_id', ':ids'))
            ->setParameter('ids', $unlinked, ArrayParameterType::INTEGER);
        $delete->executeStatement();
    }

    /**
     * A LIKE pattern matching the value anywhere, its wildcards taken literally.
     */
    private static function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }

    /**
     * The directory of a folder on disk: legacy serves the files from dir_alias, and only falls back on the
     * name for a folder it never gave an alias.
     */
    private static function directoryColumn(string $alias): string
    {
        return "COALESCE(NULLIF({$alias}.dir_alias, ''), {$alias}.dir_name)";
    }

    /**
     * The name of a folder as shown: legacy accepted names a folder may not have now ("my icons"), which give way
     * to its directory.
     */
    private static function folderNameColumn(string $alias): string
    {
        return "CASE WHEN {$alias}.dir_name REGEXP :mediaDirectoryPattern THEN {$alias}.dir_name ELSE " . self::directoryColumn($alias) . ' END';
    }

    /**
     * Leaves out a folder whose directory a folder may not have now, which legacy accepted ("cisco.v2"): no file
     * operation could name it. It stays in the database, untouched.
     */
    private static function onlyValidDirectories(QueryBuilder $qb, string $alias): void
    {
        $qb->andWhere(self::directoryColumn($alias) . ' REGEXP :mediaDirectoryPattern');
        self::bindDirectoryPattern($qb);
    }

    /**
     * Leaves out the images whose stored name cannot name a file: blank, or with surrounding spaces, which would
     * name another file once trimmed. Legacy's rows stay as they are, unread.
     */
    private static function onlyUsableFileNames(QueryBuilder $qb, string $alias): void
    {
        self::onlyNamedFiles($qb, $alias);
        $qb->andWhere("CAST({$alias}.img_path AS BINARY) = CAST(TRIM({$alias}.img_path) AS BINARY)");
    }

    /**
     * Leaves out the images whose stored name is blank: they name no file, and no media can be built from them.
     */
    private static function onlyNamedFiles(QueryBuilder $qb, string $alias): void
    {
        $qb->andWhere("TRIM({$alias}.img_path) <> ''");
    }

    private static function bindDirectoryPattern(QueryBuilder $qb): void
    {
        // the SQL counterpart of MediaDirectory::PATTERN: "\z", as "$" would also match before a final newline
        $qb->setParameter('mediaDirectoryPattern', '^[a-zA-Z0-9_-]+\\z');
    }

    /**
     * Leaves out a folder whose name or directory is a system one.
     */
    private static function excludeSystemFolders(QueryBuilder $qb, string $alias): void
    {
        // binary comparison: as MediaDirectory::isSystem(), the names match exactly
        $qb->andWhere("CAST({$alias}.dir_name AS BINARY) NOT IN (:systemFolderNames)")
            ->andWhere('CAST(' . self::directoryColumn($alias) . ' AS BINARY) NOT IN (:systemFolderNames)')
            ->setParameter('systemFolderNames', MediaDirectory::SYSTEM_NAMES, ArrayParameterType::STRING);
    }
}
