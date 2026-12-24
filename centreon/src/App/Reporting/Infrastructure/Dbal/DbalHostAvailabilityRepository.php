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
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Resource\ReportedHost;
use App\Reporting\Domain\Repository\HostAvailabilityRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A host is accessible to a restricted user when the real-time ACL cache grants it to one of their Access Groups,
 * as on the legacy pages.
 */
final readonly class DbalHostAvailabilityRepository extends DbalRepository implements HostAvailabilityRepository
{
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        private ArchiveSql $sql,
        private AccessScopeResolver $accessScopes,
        private ArchiveReader $archive,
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
        return $this->archive->totals(ResourceTypeEnum::Host, $window, $this->ofHost($hostId));
    }

    public function findDailyArchives(HostId $hostId, ArchiveWindow $window): Collection
    {
        return $this->archive->days(ResourceTypeEnum::Host, $window, $this->ofHost($hostId));
    }

    /**
     * @return \Closure(QueryBuilder): QueryBuilder
     */
    private function ofHost(HostId $hostId): \Closure
    {
        return static fn (QueryBuilder $archive): QueryBuilder => $archive
            ->andWhere('la.host_id = :hostId')
            ->setParameter('hostId', $hostId->value, ParameterType::INTEGER);
    }
}
