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

namespace App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeId;
use App\Monitoring\Domain\Model\Downtime\DowntimeStatusEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Domain\Repository\Criteria\DowntimeCriteria;
use App\Monitoring\Domain\Repository\DowntimeRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the downtimes the broker stores in the real-time database, where the ACL cache (`centreon_acl`) lives too:
 * the access scope is applied in the same query, without crossing databases.
 *
 * Finished and cancelled downtimes stay in the table as history until purged, as do the downtimes of a deleted
 * poller: that poller keeps its row, flagged deleted, and reads as none, since no engine holds them any more. A
 * downtime is listed while its host, and its service for a service downtime, are enabled: what the engines no longer
 * monitor is not shown.
 *
 * @phpstan-type DowntimeRowTypeAlias = array{
 *   downtime_id: int|string,
 *   internal_id: int|string|null,
 *   host_id: int|string,
 *   service_id: int|string,
 *   author: string|null,
 *   comment_data: string|null,
 *   entry_time: int|string|null,
 *   start_time: int|string|null,
 *   end_time: int|string|null,
 *   actual_start_time: int|string|null,
 *   actual_end_time: int|string|null,
 *   deletion_time: int|string|null,
 *   duration: int|string|null,
 *   fixed: int|string|null,
 *   started: int|string|null,
 *   cancelled: int|string|null,
 *   poller_id: int|string|null,
 *   host_name: string,
 *   host_poller_id: int|string,
 *   service_description: string|null,
 *   service_display_name: string|null,
 * }
 */
final readonly class DbalDowntimeRepository implements DowntimeRepository
{
    use DbalCriteriaApplierTrait;
    use RealTimeQueryTrait;
    private const COLUMNS = [
        'd.downtime_id',
        'd.internal_id',
        'd.host_id',
        'd.service_id',
        'd.author',
        'd.comment_data',
        'd.entry_time',
        'd.start_time',
        'd.end_time',
        'd.actual_start_time',
        'd.actual_end_time',
        'd.deletion_time',
        'd.duration',
        'd.fixed',
        'd.started',
        'd.cancelled',
        // The poller whose engine holds the downtime, and gave it its engine id; none once deleted.
        'i.instance_id AS poller_id',
        'h.name AS host_name',
        // The poller that monitors the host now, which may differ from the one holding an old downtime.
        'h.instance_id AS host_poller_id',
        's.description AS service_description',
        's.display_name AS service_display_name',
    ];

    // The status rules of Downtime::statusAt(), in SQL: the broker stores an unset flag or time as null or 0.
    private const NOT_CANCELLED = '(d.cancelled IS NULL OR d.cancelled <> 1)';
    private const NOT_STARTED = '(d.started IS NULL OR d.started <> 1)';
    private const NOT_ENDED = '(d.actual_end_time IS NULL OR d.actual_end_time = 0) AND (d.deletion_time IS NULL OR d.deletion_time = 0)';

    /**
     * @param TransformerInterface<DowntimeRowTypeAlias, Downtime> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $connection,
        #[Autowire(service: DowntimeTransformer::class)]
        private TransformerInterface $transformer,
        private AccessScopeResolver $accessScopes,
    ) {
    }

    public function findAll(DowntimeCriteria $criteria): \IteratorAggregate&\Countable
    {
        $scope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...), AccessGroupId::class);
        if ($scope->allowsNothing()) {
            return $this->emptyResult($criteria, Downtime::class);
        }

        $qb = $this->createDowntimesQuery($scope);
        $this->filter($qb, $criteria);

        $mapping = $criteria->getFieldMapping();
        foreach ($criteria->getSort() as $field => $direction) {
            if (isset($mapping[$field])) {
                $qb->addOrderBy($mapping[$field], $direction === SortDirectionEnum::DESC ? 'DESC' : 'ASC');
            }
        }

        // The tie-breaker that keeps pages deterministic.
        $qb->addOrderBy('d.downtime_id', 'DESC');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            return $this->fetchDowntimes($qb);
        }

        $this->applyPagination($qb, $pagination);
        $count = $this->countMatching($qb, 'COUNT(*)');

        return new InMemoryPaginator(
            items: $this->fetchDowntimes($qb),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function findOne(DowntimeId $id, ActingUser $actor): ?Downtime
    {
        $scope = $this->accessScopes->serviceAccessGroups($actor);
        if ($scope->allowsNothing()) {
            return null;
        }

        $qb = $this->createDowntimesQuery($scope);
        $qb->andWhere($qb->expr()->eq('d.downtime_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)));

        /** @var DowntimeRowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();

        return $row === false ? null : $this->transformer->transform($row);
    }

    /**
     * The downtimes of enabled resources the scope allows.
     *
     * The scope is checked with two EXISTS on `centreon_acl`, one per kind of downtime, rather than one EXISTS
     * whose service condition would be an OR: each of them then reads the (host_id, service_id, group_id) index by
     * its full prefix. A host is granted by its row without a service, a service by its own row only.
     *
     * @param AccessScope<AccessGroupId> $scope
     */
    private function createDowntimesQuery(AccessScope $scope): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select(...self::COLUMNS)
            ->from('downtimes', 'd')
            ->innerJoin('d', 'hosts', 'h', 'h.host_id = d.host_id AND h.enabled = 1')
            ->leftJoin('d', 'instances', 'i', 'i.instance_id = d.instance_id AND i.deleted = 0')
            ->leftJoin('d', 'services', 's', 's.host_id = d.host_id AND s.service_id = d.service_id AND s.enabled = 1')
            ->where('d.service_id = 0 OR s.service_id IS NOT NULL');

        if (! $scope->isUnrestricted()) {
            $groupIds = $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER);
            $qb->andWhere(
                "(d.service_id = 0 AND EXISTS (
                    SELECT 1 FROM centreon_acl acl
                    WHERE acl.host_id = d.host_id AND acl.service_id IS NULL AND acl.group_id IN ({$groupIds})
                ))
                OR (d.service_id <> 0 AND EXISTS (
                    SELECT 1 FROM centreon_acl acl
                    WHERE acl.host_id = d.host_id AND acl.service_id = d.service_id AND acl.group_id IN ({$groupIds})
                ))"
            );
        }

        return $qb;
    }

    private function filter(QueryBuilder $qb, DowntimeCriteria $criteria): void
    {
        if (($search = $criteria->getSearch()) !== null) {
            $pattern = $qb->createNamedParameter($this->containing($search));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('h.name', $pattern),
                $qb->expr()->like('s.display_name', $pattern),
                $qb->expr()->like('d.author', $pattern),
                $qb->expr()->like('d.comment_data', $pattern),
            ));
        }

        // The description as well: meta services show a display name of their own, and CLAPI links name services by
        // their description.
        if (($serviceName = $criteria->getServiceName()) !== null) {
            $pattern = $qb->createNamedParameter($this->containing($serviceName));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('s.display_name', $pattern),
                $qb->expr()->like('s.description', $pattern),
            ));
        }

        $likes = [
            'h.name' => $criteria->getHostName(),
            'd.author' => $criteria->getAuthor(),
            'd.comment_data' => $criteria->getComment(),
        ];
        foreach ($likes as $column => $value) {
            if ($value !== null) {
                $qb->andWhere($qb->expr()->like($column, $qb->createNamedParameter($this->containing($value))));
            }
        }

        $resourceType = $criteria->getResourceType();
        if ($resourceType instanceof MonitoredResourceTypeEnum) {
            $qb->andWhere($resourceType === MonitoredResourceTypeEnum::Host ? 'd.service_id = 0' : 'd.service_id <> 0');
        }

        $statuses = $criteria->getStatuses();
        $readAt = $criteria->getStatusesAt();
        if ($readAt instanceof \DateTimeImmutable && count($statuses) < count(DowntimeStatusEnum::cases())) {
            $timestamp = $readAt->getTimestamp();
            $now = $qb->createNamedParameter($timestamp, ParameterType::INTEGER);
            $cutoff = $qb->createNamedParameter($timestamp - Downtime::STALE_AFTER, ParameterType::INTEGER);
            $qb->andWhere($qb->expr()->or(...array_map(
                fn (DowntimeStatusEnum $status): string => $this->statusCondition($status, $now, $cutoff),
                $statuses,
            )));

            // Implied by each active status, and alone on a top-level condition: the optimizer ranges on the end
            // time index instead of reading the whole history.
            $onlyActive = array_filter($statuses, static fn (DowntimeStatusEnum $status): bool => ! $status->isActive()) === [];
            if ($onlyActive) {
                $qb->andWhere("d.end_time > {$cutoff}");
            }
        }

        // Compared byte for byte, as Downtime::isRecurrent() does: the column's collation ignores case.
        if (($recurrent = $criteria->getRecurrent()) !== null) {
            $prefix = $qb->createNamedParameter($this->startingWith(Downtime::RECURRENT_COMMENT_PREFIX));
            $qb->andWhere($recurrent
                ? "CAST(d.comment_data AS BINARY) LIKE {$prefix}"
                : "(d.comment_data IS NULL OR CAST(d.comment_data AS BINARY) NOT LIKE {$prefix})");
        }
    }

    /**
     * A scheduled downtime is bounded by its end time; a started one by the end time past which it is stale.
     *
     * @param string $now the placeholder of the current timestamp
     * @param string $cutoff the placeholder of the timestamp Downtime::STALE_AFTER before now
     */
    private function statusCondition(DowntimeStatusEnum $status, string $now, string $cutoff): string
    {
        return match ($status) {
            DowntimeStatusEnum::Cancelled => 'd.cancelled = 1',
            DowntimeStatusEnum::Finished => self::NOT_CANCELLED . ' AND (d.actual_end_time > 0 OR d.deletion_time > 0 OR ('
                . self::NOT_STARTED . " AND (d.end_time IS NULL OR d.end_time <= {$now})) OR ("
                . "d.started = 1 AND (d.end_time IS NULL OR d.end_time <= {$cutoff})))",
            DowntimeStatusEnum::InProgress => self::NOT_CANCELLED . ' AND d.started = 1 AND ' . self::NOT_ENDED
                . " AND d.end_time > {$cutoff}",
            DowntimeStatusEnum::Scheduled => self::NOT_CANCELLED . ' AND ' . self::NOT_STARTED . ' AND ' . self::NOT_ENDED
                . " AND d.end_time > {$now}",
        };
    }

    /**
     * @return Collection<Downtime>
     */
    private function fetchDowntimes(QueryBuilder $qb): Collection
    {
        /** @var list<DowntimeRowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(
            array_map(fn (array $row): Downtime => $this->transformer->transform($row), $rows),
            Downtime::class,
        );
    }
}
