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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\Reporting\Domain\Model\Availability\ArchiveTotals;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Resource\ReportedHost;
use App\Reporting\Domain\Repository\HostAvailabilityRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A host is accessible to a restricted user when the real-time ACL cache grants it to one of their Access Groups,
 * as on the legacy pages.
 *
 * @phpstan-import-type ArchiveTotalsToTransformTypeAlias from ArchiveTotalsTransformer
 */
final readonly class DbalHostAvailabilityRepository extends DbalRepository implements HostAvailabilityRepository
{
    /**
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, ArchiveTotals> $archiveTotalsTransformer
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, DailyArchive> $dailyArchiveTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        private ArchiveSql $sql,
        private AccessScopeResolver $accessScopes,
        #[Autowire(service: ArchiveTotalsTransformer::class)]
        private TransformerInterface $archiveTotalsTransformer,
        #[Autowire(service: DailyArchiveTransformer::class)]
        private TransformerInterface $dailyArchiveTransformer,
    ) {
    }

    public function findHost(HostId $hostId, ActingUser $actor): ?ReportedHost
    {
        $scope = $this->accessScopes->serviceAccessGroups($actor);
        if ($scope->allowsNothing()) {
            return null;
        }

        $queryBuilder = $this->connection->createQueryBuilder();
        $queryBuilder
            ->select('h.host_id', 'h.host_name')
            ->from('host', 'h')
            ->where('h.host_id = :hostId')
            ->andWhere("h.host_register = '1'")
            ->setParameter('hostId', $hostId->value, ParameterType::INTEGER);
        $this->sql->applyHostAccess($queryBuilder, 'h.host_id', $scope);

        /** @var array{host_id: int|string, host_name: string}|false $row */
        $row = $queryBuilder->executeQuery()->fetchAssociative();

        return $row === false ? null : new ReportedHost(new HostId((int) $row['host_id']), $row['host_name']);
    }

    public function getArchiveTotals(HostId $hostId, ArchiveWindow $window): ArchiveTotals
    {
        if ($window->isEmpty()) {
            return ArchiveTotals::none(ResourceTypeEnum::Host);
        }

        $queryBuilder = $this->connection->createQueryBuilder();
        $queryBuilder
            ->select(...ArchiveSql::aggregates(ResourceTypeEnum::Host, 'lah'))
            ->from($this->sql->realTimeTable(ArchiveSql::HOST_ARCHIVE), 'lah')
            ->where('lah.host_id = :hostId')
            ->setParameter('hostId', $hostId->value, ParameterType::INTEGER);
        $this->sql->applyWindow($queryBuilder, 'lah', $window);

        $row = ArchiveSql::fetchAggregate($queryBuilder);

        return $this->archiveTotalsTransformer->transform(['type' => ResourceTypeEnum::Host->value, 'row' => $row]);
    }

    public function findDailyArchives(HostId $hostId, ArchiveWindow $window): Collection
    {
        if ($window->isEmpty()) {
            return new Collection([], DailyArchive::class);
        }

        $queryBuilder = $this->connection->createQueryBuilder();
        $queryBuilder
            ->select('lah.date_start', 'lah.date_end', ...ArchiveSql::aggregates(ResourceTypeEnum::Host, 'lah'))
            ->from($this->sql->realTimeTable(ArchiveSql::HOST_ARCHIVE), 'lah')
            ->where('lah.host_id = :hostId')
            ->setParameter('hostId', $hostId->value, ParameterType::INTEGER)
            ->groupBy('lah.date_start', 'lah.date_end')
            ->orderBy('lah.date_start');
        $this->sql->applyWindow($queryBuilder, 'lah', $window);

        return new Collection(
            array_map(
                fn (array $row): DailyArchive => $this->dailyArchiveTransformer->transform(['type' => ResourceTypeEnum::Host->value, 'row' => $row]),
                ArchiveSql::fetchRows($queryBuilder),
            ),
            DailyArchive::class,
        );
    }
}
