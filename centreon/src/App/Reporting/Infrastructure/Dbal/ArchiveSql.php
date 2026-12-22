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
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * The SQL the availability repositories share, run on the configuration connection: the archive of the reporting
 * cron and the real-time ACL cache live in the real-time database, read across databases, as legacy does (see
 * ADR-0015, amendment on services).
 *
 * The archive tables hold one row per resource and day. Their indexes: the resource id, the start and the end of
 * the day, one each.
 */
final readonly class ArchiveSql
{
    public const HOST_ARCHIVE = 'log_archive_host';
    public const SERVICE_ARCHIVE = 'log_archive_service';

    /**
     * The archive column of each status, and of the alerts of each known one.
     */
    private const COLUMNS = [
        'up' => ['UPTimeScheduled', 'UPnbEvent'],
        'down' => ['DOWNTimeScheduled', 'DOWNnbEvent'],
        'unreachable' => ['UNREACHABLETimeScheduled', 'UNREACHABLEnbEvent'],
        'ok' => ['OKTimeScheduled', 'OKnbEvent'],
        'warning' => ['WARNINGTimeScheduled', 'WARNINGnbEvent'],
        'critical' => ['CRITICALTimeScheduled', 'CRITICALnbEvent'],
        'unknown' => ['UNKNOWNTimeScheduled', 'UNKNOWNnbEvent'],
        'downtime' => ['MaintenanceTime', null],
        'undetermined' => ['UNDETERMINEDTimeScheduled', null],
    ];
    private const SECONDS_PER_DAY = 86_400;

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(env: 'dbcstg')]
        private string $realTimeDatabaseName,
    ) {
    }

    /**
     * A table of the real-time database, qualified for the configuration connection.
     */
    public function realTimeTable(string $table): string
    {
        return $this->connection->quoteSingleIdentifier($this->realTimeDatabaseName) . '.' . $table;
    }

    public static function archiveTable(ResourceTypeEnum $type): string
    {
        return $type === ResourceTypeEnum::Host ? self::HOST_ARCHIVE : self::SERVICE_ARCHIVE;
    }

    /**
     * The select expressions of the archive of a type, by status: the time as `<status>`, the alerts of a known status
     * as `<status>_alerts`, each aggregated with `$function`, SUM to add the days up or AVG for the average member.
     * The alerts always add up.
     *
     * @return list<string>
     */
    public static function aggregates(ResourceTypeEnum $type, string $alias, string $function = 'SUM'): array
    {
        $expressions = [];
        foreach ($type->statuses() as $status) {
            [$timeColumn, $alertsColumn] = self::COLUMNS[$status->value];
            $expressions[] = "{$function}(COALESCE({$alias}.{$timeColumn}, 0)) AS {$status->value}";
            if ($alertsColumn !== null) {
                $expressions[] = "SUM(COALESCE({$alias}.{$alertsColumn}, 0)) AS {$status->value}_alerts";
            }
        }

        return $expressions;
    }

    /**
     * The aggregates of a type, read from the derived table `$alias` that {@see aggregates()} selected, as a member
     * without any archived day spends no time and raises no alert.
     *
     * @return list<string>
     */
    public static function joinedAggregates(ResourceTypeEnum $type, string $alias): array
    {
        $expressions = [];
        foreach ($type->statuses() as $status) {
            $expressions[] = "COALESCE({$alias}.{$status->value}, 0) AS {$status->value}";
            if ($status->isKnown()) {
                $expressions[] = "COALESCE({$alias}.{$status->value}_alerts, 0) AS {$status->value}_alerts";
            }
        }

        return $expressions;
    }

    /**
     * The select expressions of the average member of a set, over the members joined to the derived table `$alias`
     * that {@see aggregates()} selected: the members as `member_count`, then the columns of {@see aggregates()}. A
     * member without any archived day counts, and spends no time in the statuses the archive holds.
     *
     * The undetermined time is averaged over the members: for each, the time of the period, `$periodParameter`, that
     * its archive does not account for.
     *
     * @return list<string>
     */
    public static function memberAverages(ResourceTypeEnum $type, string $alias, string $periodParameter): array
    {
        $expressions = ['COUNT(*) AS member_count'];
        foreach ($type->statuses() as $status) {
            $time = $status === AvailabilityStatusEnum::Undetermined
                ? "GREATEST(0, {$periodParameter} - " . self::accountedTime($type, $alias) . ')'
                : "COALESCE({$alias}.{$status->value}, 0)";
            $expressions[] = "AVG({$time}) AS {$status->value}";
            if ($status->isKnown()) {
                $expressions[] = "SUM(COALESCE({$alias}.{$status->value}_alerts, 0)) AS {$status->value}_alerts";
            }
        }

        return $expressions;
    }

    /**
     * The expression of the time a member, read from the derived table `$alias`, spent in a status or in every
     * status but the undetermined one. The undetermined time of a period is the time of its reporting days left
     * once the others are accounted for: it sorts as the reverse of this sum.
     */
    public static function accountedTime(ResourceTypeEnum $type, string $alias): string
    {
        return self::timeIn(array_filter(
            $type->statuses(),
            static fn (AvailabilityStatusEnum $status): bool => $status !== AvailabilityStatusEnum::Undetermined,
        ), $alias);
    }

    /**
     * The expression of the time a member, read from the derived table `$alias`, spent in a known status.
     */
    public static function knownTime(ResourceTypeEnum $type, string $alias): string
    {
        return self::timeIn($type->knownStatuses(), $alias);
    }

    /**
     * Keeps the archived days of the window. The cron archives the reporting hours of the days of the time zone of the
     * system, which may not be the one PHP counts the days of a period in: an archived day belongs to the day of the
     * period that holds its middle, as {@see DailyArchive::dayIn()} tells.
     *
     * @param ArchiveWindow $window not empty: an empty window keeps nothing, which the caller answers without a query
     */
    public function applyWindow(QueryBuilder $queryBuilder, string $alias, ArchiveWindow $window, string $prefix = 'window'): void
    {
        // the bounds of the columns, wide enough for a day astride those of the window, serve the index and the
        // partitions; reporting hours that end before they start archive nothing
        $queryBuilder
            ->andWhere("{$alias}.date_start > :{$prefix}_earliest AND {$alias}.date_start < :{$prefix}_end")
            ->andWhere("{$alias}.date_end > :{$prefix}_start AND {$alias}.date_end < :{$prefix}_latest")
            ->andWhere("{$alias}.date_end > {$alias}.date_start")
            ->setParameter("{$prefix}_earliest", $window->start - self::SECONDS_PER_DAY, ParameterType::INTEGER)
            ->setParameter("{$prefix}_start", $window->start, ParameterType::INTEGER)
            ->setParameter("{$prefix}_end", $window->end, ParameterType::INTEGER)
            ->setParameter("{$prefix}_latest", $window->end + self::SECONDS_PER_DAY, ParameterType::INTEGER);

        $middle = "({$alias}.date_start + {$alias}.date_end) / 2";
        $days = [];
        foreach ($window->reportingDays as $index => $range) {
            $days[] = "({$middle} >= :{$prefix}_from_{$index} AND {$middle} < :{$prefix}_until_{$index})";
            $queryBuilder
                ->setParameter("{$prefix}_from_{$index}", $range->start, ParameterType::INTEGER)
                ->setParameter("{$prefix}_until_{$index}", $range->end, ParameterType::INTEGER);
        }
        if ($days !== []) {
            $queryBuilder->andWhere('(' . implode(' OR ', $days) . ')');
        }
    }

    /**
     * Keeps the hosts the ACL cache grants to one of the scope's Access Groups. Nothing to add for an unrestricted
     * scope.
     *
     * @param AccessScope<AccessGroupId> $scope not restricted to nothing, which the caller answers without a query
     */
    public function applyHostAccess(QueryBuilder $queryBuilder, string $hostColumn, AccessScope $scope, string $prefix = 'acl'): void
    {
        if ($scope->isUnrestricted()) {
            return;
        }

        $queryBuilder
            ->andWhere(sprintf(
                'EXISTS (SELECT 1 FROM %s %s_acl WHERE %2$s_acl.host_id = %s AND %2$s_acl.service_id IS NULL AND %2$s_acl.group_id IN (:%2$s_groups))',
                $this->realTimeTable('centreon_acl'),
                $prefix,
                $hostColumn,
            ))
            ->setParameter("{$prefix}_groups", $scope->allowedIdValues(), ArrayParameterType::INTEGER);
    }

    /**
     * Keeps the (host, service) pairs the ACL cache grants to one of the scope's Access Groups. Nothing to add for an
     * unrestricted scope.
     *
     * @param AccessScope<AccessGroupId> $scope not restricted to nothing, which the caller answers without a query
     */
    public function applyServiceAccess(QueryBuilder $queryBuilder, string $hostColumn, string $serviceColumn, AccessScope $scope, string $prefix = 'acl'): void
    {
        if ($scope->isUnrestricted()) {
            return;
        }

        $queryBuilder
            ->andWhere(sprintf(
                'EXISTS (SELECT 1 FROM %s %s_acl WHERE %2$s_acl.host_id = %s AND %2$s_acl.service_id = %s AND %2$s_acl.group_id IN (:%2$s_groups))',
                $this->realTimeTable('centreon_acl'),
                $prefix,
                $hostColumn,
                $serviceColumn,
            ))
            ->setParameter("{$prefix}_groups", $scope->allowedIdValues(), ArrayParameterType::INTEGER);
    }

    /**
     * The rows of an archive query: scalar columns only.
     *
     * @return list<array<string, int|float|string|null>>
     */
    public static function fetchRows(QueryBuilder $queryBuilder): array
    {
        $rows = $queryBuilder->executeQuery()->fetchAllAssociative();
        foreach ($rows as $row) {
            Assert::allNullOrScalar($row, 'An archive query selects scalar columns only.');
        }

        /** @var list<array<string, int|float|string|null>> $rows */
        return $rows;
    }

    /**
     * The row of an aggregate query without GROUP BY, which always answers one.
     *
     * @return array<string, int|float|string|null>
     */
    public static function fetchAggregate(QueryBuilder $queryBuilder): array
    {
        $rows = self::fetchRows($queryBuilder);
        Assert::count($rows, 1, 'An aggregate without GROUP BY always answers one row.');

        return $rows[0];
    }

    /**
     * Binds the parameters of a query embedded in another one, a derived table or a subquery.
     */
    public static function copyParameters(QueryBuilder $source, QueryBuilder $target): void
    {
        foreach ($source->getParameters() as $name => $value) {
            Assert::string($name, 'The embedded queries bind named parameters only.');
            $target->setParameter($name, $value, $source->getParameterType($name));
        }
    }

    /**
     * Escapes the LIKE wildcards of a text to search for.
     */
    public static function contains(string $text): string
    {
        return '%' . addcslashes($text, '%_\\') . '%';
    }

    /**
     * @param array<AvailabilityStatusEnum> $statuses
     */
    private static function timeIn(array $statuses, string $alias): string
    {
        return '(' . implode(' + ', array_map(
            static fn (AvailabilityStatusEnum $status): string => "COALESCE({$alias}.{$status->value}, 0)",
            $statuses,
        )) . ')';
    }
}
