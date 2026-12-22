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

namespace App\Reporting\Infrastructure\Dbal;

use App\Reporting\Domain\Model\Availability\ArchiveTotals;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the archive of the resources a repository selects: its `$select` restricts the query on the archive table,
 * aliased `la`, to them.
 *
 * @phpstan-import-type ArchiveTotalsToTransformTypeAlias from ArchiveTotalsTransformer
 */
final readonly class ArchiveReader
{
    /**
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, ArchiveTotals> $totalsTransformer
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, DailyArchive> $dayTransformer
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, MembersArchive> $membersTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        private ArchiveSql $sql,
        #[Autowire(service: ArchiveTotalsTransformer::class)]
        private TransformerInterface $totalsTransformer,
        #[Autowire(service: DailyArchiveTransformer::class)]
        private TransformerInterface $dayTransformer,
        #[Autowire(service: MembersArchiveTransformer::class)]
        private TransformerInterface $membersTransformer,
    ) {
    }

    /**
     * The days of the window added up.
     *
     * @param \Closure(QueryBuilder): mixed $select
     */
    public function totals(ResourceTypeEnum $type, ArchiveWindow $window, \Closure $select): ArchiveTotals
    {
        if ($window->isEmpty()) {
            return ArchiveTotals::none($type);
        }

        $archive = $this->archive($type, $window, $select)->select(...ArchiveSql::aggregates($type, 'la'));

        return $this->totalsTransformer->transform(['type' => $type->value, 'row' => ArchiveSql::fetchAggregate($archive)]);
    }

    /**
     * The archived days of the window, oldest first.
     *
     * @param \Closure(QueryBuilder): mixed $select
     * @param string $function SUM for one resource, AVG for the average member of a set
     *
     * @return Collection<DailyArchive>
     */
    public function days(ResourceTypeEnum $type, ArchiveWindow $window, \Closure $select, string $function = 'SUM'): Collection
    {
        if ($window->isEmpty()) {
            return new Collection([], DailyArchive::class);
        }

        $archive = $this->archive($type, $window, $select)
            ->select('la.date_start', 'la.date_end', ...ArchiveSql::aggregates($type, 'la', $function))
            ->groupBy('la.date_start', 'la.date_end')
            ->orderBy('la.date_start');

        return new Collection(
            array_map(
                fn (array $row): DailyArchive => $this->dayTransformer->transform(['type' => $type->value, 'row' => $row]),
                ArchiveSql::fetchRows($archive),
            ),
            DailyArchive::class,
        );
    }

    /**
     * Joins to the members, as `a`, what the archive holds for each over the window; nothing for a member without any
     * archived day.
     *
     * @param array<string, string> $columns the column of the members that holds each id of the archive
     * @param \Closure(QueryBuilder): mixed $select
     */
    public function joinTo(QueryBuilder $members, string $alias, array $columns, ResourceTypeEnum $type, ArchiveWindow $window, \Closure $select): void
    {
        $ids = array_map(static fn (string $id): string => "la.{$id}", array_keys($columns));
        $archive = $this->archive($type, $window, $select)
            ->select(...$ids, ...ArchiveSql::aggregates($type, 'la'))
            ->groupBy(...$ids);

        $members->leftJoin($alias, '(' . $archive->getSQL() . ')', 'a', implode(' AND ', array_map(
            static fn (string $id, string $column): string => "a.{$id} = {$column}",
            array_keys($columns),
            $columns,
        )));
        ArchiveSql::copyParameters($archive, $members);
    }

    /**
     * The average member, computed in SQL whatever the number of members.
     *
     * @param QueryBuilder $members joined to their archive by {@see joinTo()}, selecting nothing yet
     */
    public function average(QueryBuilder $members, ResourceTypeEnum $type, ReportingDuration $duration): MembersArchive
    {
        $members
            ->select(...ArchiveSql::memberAverages($type, 'a', ':average_period'))
            ->setParameter('average_period', $duration->reported, ParameterType::INTEGER);

        return $this->membersTransformer->transform(['type' => $type->value, 'row' => ArchiveSql::fetchAggregate($members)]);
    }

    /**
     * @param \Closure(QueryBuilder): mixed $select
     */
    private function archive(ResourceTypeEnum $type, ArchiveWindow $window, \Closure $select): QueryBuilder
    {
        $archive = $this->connection->createQueryBuilder()->from($this->sql->archiveTable($type), 'la');
        $select($archive);
        if ($window->isEmpty()) {
            // no reporting day: nothing archived counts
            return $archive->andWhere('1 = 0');
        }
        $this->sql->applyWindow($archive, 'la', $window);

        return $archive;
    }
}
