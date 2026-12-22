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

use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Webmozart\Assert\Assert;

/**
 * Sorts, pages, counts and averages the members of a report in SQL, whatever their number: the archive of every
 * member is aggregated in a derived table `a`, joined to the members.
 *
 * @phpstan-import-type ArchiveTotalsToTransformTypeAlias from ArchiveTotalsTransformer
 */
trait MemberListingTrait
{
    /**
     * The average member, computed in SQL whatever the number of members.
     *
     * @param QueryBuilder $members the members joined to their aggregates, selecting nothing yet
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, MembersArchive> $transformer
     */
    private function averageMembers(
        QueryBuilder $members,
        ResourceTypeEnum $type,
        ReportingDuration $duration,
        TransformerInterface $transformer,
    ): MembersArchive {
        $members
            ->select(...ArchiveSql::memberAverages($type, 'a', ':average_period'))
            ->setParameter('average_period', $duration->reported, ParameterType::INTEGER);

        return $transformer->transform(['type' => $type->value, 'row' => ArchiveSql::fetchAggregate($members)]);
    }

    /**
     * @template T of object
     *
     * @param QueryBuilder $listing the members joined to their aggregates, filtered
     * @param QueryBuilder $counting the members, filtered alike, selecting nothing yet
     * @param array{name: string, host_name?: string, id: list<string>} $columns the name columns, and the id columns
     *                                                                           breaking ties
     * @param \Closure(array<string, int|float|string|null>): T $transform
     * @param class-string<T> $className
     *
     * @return Collection<T>|Paginator<T>
     */
    private function listMembers(
        QueryBuilder $listing,
        QueryBuilder $counting,
        AvailabilityMemberCriteria $criteria,
        array $columns,
        \Closure $transform,
        string $className,
    ): Collection|Paginator {
        $this->applyMemberSort($listing, $criteria, $columns);

        $pagination = $criteria->getPagination();
        if ($pagination instanceof Pagination) {
            $listing->setFirstResult($pagination->getOffset())->setMaxResults($pagination->itemsPerPage);
        }

        $members = new Collection(
            array_map($transform, ArchiveSql::fetchRows($listing)),
            $className,
        );

        if (! $pagination instanceof Pagination) {
            return $members;
        }

        $count = $counting->select('COUNT(*)')->executeQuery()->fetchOne();
        Assert::numeric($count);

        return new InMemoryPaginator(
            items: $members,
            totalItems: (int) $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $className
     *
     * @return Collection<T>|Paginator<T>
     */
    private function noMember(AvailabilityMemberCriteria $criteria, string $className): Collection|Paginator
    {
        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            return new Collection([], $className);
        }

        return new InMemoryPaginator(
            items: new Collection([], $className),
            totalItems: 0,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    /**
     * @param array{name: string, host_name?: string, id: list<string>} $columns
     */
    private function applyMemberSort(QueryBuilder $listing, AvailabilityMemberCriteria $criteria, array $columns): void
    {
        $type = $criteria->type;
        foreach ($criteria->getSort() as $field => $direction) {
            $descending = $direction === SortDirectionEnum::DESC;
            $status = AvailabilityMemberCriteria::statusOf($field);
            if ($status === AvailabilityStatusEnum::Undetermined) {
                // the less time the archive accounts for, the more undetermined
                $listing->addOrderBy(ArchiveSql::accountedTime($type, 'a'), $descending ? 'ASC' : 'DESC');

                continue;
            }

            if ($field === AvailabilityMemberCriteria::SORT_AVAILABILITY) {
                // a member whose status is never known has no availability: last, whatever the direction
                $known = ArchiveSql::knownTime($type, 'a');
                $listing
                    ->addOrderBy("{$known} = 0", 'ASC')
                    ->addOrderBy("COALESCE(a.{$type->availableStatus()->value}, 0) / {$known}", $descending ? 'DESC' : 'ASC');

                continue;
            }

            $expression = match (true) {
                $status instanceof AvailabilityStatusEnum => "COALESCE(a.{$status->value}, 0)",
                $field === AvailabilityMemberCriteria::SORT_NAME => $columns['name'],
                $field === AvailabilityMemberCriteria::SORT_HOST_NAME => $columns['host_name'] ?? null,
                $field === AvailabilityMemberCriteria::SORT_TOTAL_ALERTS => $this->totalAlertsExpression($criteria),
                default => null,
            };
            Assert::notNull($expression, sprintf('Cannot sort the members on "%s".', $field));
            $listing->addOrderBy($expression, $descending ? 'DESC' : 'ASC');
        }

        // a stable order across pages
        $listing->addOrderBy($columns['name'], 'ASC');
        foreach ($columns['id'] as $idColumn) {
            $listing->addOrderBy($idColumn, 'ASC');
        }
    }

    private function totalAlertsExpression(AvailabilityMemberCriteria $criteria): string
    {
        return '(' . implode(' + ', array_map(
            static fn (AvailabilityStatusEnum $status): string => "COALESCE(a.{$status->value}_alerts, 0)",
            $criteria->type->knownStatuses(),
        )) . ')';
    }
}
