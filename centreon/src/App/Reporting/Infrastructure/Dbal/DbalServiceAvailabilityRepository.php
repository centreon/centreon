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
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\Reporting\Domain\Model\Availability\ArchiveTotals;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Availability\ServiceArchive;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Model\Resource\ReportedHost;
use App\Reporting\Domain\Model\Resource\ReportedService;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Reporting\Domain\Repository\ServiceAvailabilityRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * A service of a host is linked to the host, or to one of its host groups. A restricted user reports on the
 * (host, service) pairs the real-time ACL cache grants to one of their Access Groups only, as on the legacy pages.
 *
 * @phpstan-import-type ArchiveRowTypeAlias from ArchiveTotalsTransformer
 * @phpstan-import-type ArchiveTotalsToTransformTypeAlias from ArchiveTotalsTransformer
 */
final readonly class DbalServiceAvailabilityRepository extends DbalRepository implements ServiceAvailabilityRepository
{
    use MemberListingTrait;

    /**
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, ArchiveTotals> $archiveTotalsTransformer
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, DailyArchive> $dailyArchiveTransformer
     * @param TransformerInterface<ArchiveRowTypeAlias, ServiceArchive> $serviceArchiveTransformer
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, MembersArchive> $membersArchiveTransformer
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
        #[Autowire(service: ServiceArchiveTransformer::class)]
        private TransformerInterface $serviceArchiveTransformer,
        #[Autowire(service: MembersArchiveTransformer::class)]
        private TransformerInterface $membersArchiveTransformer,
    ) {
    }

    public function findService(HostId $hostId, ServiceId $serviceId, ActingUser $actor): ?ReportedService
    {
        $scope = $this->accessScopes->serviceAccessGroups($actor);
        if ($scope->allowsNothing()) {
            return null;
        }

        $queryBuilder = $this->servicesOf($hostId, $scope, 'service')
            ->select('s.service_id', 's.service_description', 'h.host_id', 'h.host_name')
            ->andWhere('s.service_id = :serviceId')
            ->setParameter('serviceId', $serviceId->value, ParameterType::INTEGER);

        /** @var array{service_id: int|string, service_description: string, host_id: int|string, host_name: string}|false $row */
        $row = $queryBuilder->executeQuery()->fetchAssociative();

        return $row === false ? null : new ReportedService(
            new ServiceId((int) $row['service_id']),
            $row['service_description'],
            new ReportedHost(new HostId((int) $row['host_id']), $row['host_name']),
        );
    }

    public function getArchiveTotals(HostId $hostId, ServiceId $serviceId, ArchiveWindow $window): ArchiveTotals
    {
        if ($window->isEmpty()) {
            return ArchiveTotals::none(ResourceTypeEnum::Service);
        }

        $queryBuilder = $this->connection->createQueryBuilder()
            ->select(...ArchiveSql::aggregates(ResourceTypeEnum::Service, 'las'))
            ->from($this->sql->realTimeTable(ArchiveSql::SERVICE_ARCHIVE), 'las')
            ->where('las.host_id = :hostId')
            ->andWhere('las.service_id = :serviceId')
            ->setParameter('hostId', $hostId->value, ParameterType::INTEGER)
            ->setParameter('serviceId', $serviceId->value, ParameterType::INTEGER);
        $this->sql->applyWindow($queryBuilder, 'las', $window);

        $row = ArchiveSql::fetchAggregate($queryBuilder);

        return $this->archiveTotalsTransformer->transform(['type' => ResourceTypeEnum::Service->value, 'row' => $row]);
    }

    public function findDailyArchives(HostId $hostId, ServiceId $serviceId, ArchiveWindow $window): Collection
    {
        if ($window->isEmpty()) {
            return new Collection([], DailyArchive::class);
        }

        $queryBuilder = $this->connection->createQueryBuilder()
            ->select('las.date_start', 'las.date_end', ...ArchiveSql::aggregates(ResourceTypeEnum::Service, 'las'))
            ->from($this->sql->realTimeTable(ArchiveSql::SERVICE_ARCHIVE), 'las')
            ->where('las.host_id = :hostId')
            ->andWhere('las.service_id = :serviceId')
            ->setParameter('hostId', $hostId->value, ParameterType::INTEGER)
            ->setParameter('serviceId', $serviceId->value, ParameterType::INTEGER)
            ->groupBy('las.date_start', 'las.date_end')
            ->orderBy('las.date_start');
        $this->sql->applyWindow($queryBuilder, 'las', $window);

        return new Collection(
            array_map(
                fn (array $row): DailyArchive => $this->dailyArchiveTransformer->transform(['type' => ResourceTypeEnum::Service->value, 'row' => $row]),
                ArchiveSql::fetchRows($queryBuilder),
            ),
            DailyArchive::class,
        );
    }

    public function getHostServicesArchive(HostId $hostId, ActingUser $actor, ArchiveWindow $window, ReportingDuration $duration): MembersArchive
    {
        $scope = $this->accessScopes->serviceAccessGroups($actor);
        if ($scope->allowsNothing()) {
            return MembersArchive::none(ResourceTypeEnum::Service);
        }

        $members = $this->enabledServicesOf($hostId, $scope, null);
        $this->joinArchive($members, $hostId, $window);

        return $this->averageMembers($members, ResourceTypeEnum::Service, $duration, $this->membersArchiveTransformer);
    }

    public function findHostServices(HostId $hostId, AvailabilityMemberCriteria $criteria): Collection|Paginator
    {
        Assert::same($criteria->type, ResourceTypeEnum::Service);
        $scope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...));
        if ($scope->allowsNothing()) {
            return $this->noMember($criteria, ServiceArchive::class);
        }

        $listing = $this->enabledServicesOf($hostId, $scope, $criteria->getName());
        $counting = $this->enabledServicesOf($hostId, $scope, $criteria->getName());

        $this->joinArchive($listing, $hostId, $criteria->window);
        $listing
            ->addSelect(
                's.service_id',
                's.service_description AS service_name',
                'h.host_id',
                'h.host_name',
                ...ArchiveSql::joinedAggregates(ResourceTypeEnum::Service, 'a'),
            );

        return $this->listMembers(
            $listing,
            $counting,
            $criteria,
            ['name' => 's.service_description', 'host_name' => 'h.host_name', 'id' => ['s.service_id']],
            fn (array $row): ServiceArchive => $this->serviceArchiveTransformer->transform($row),
            ServiceArchive::class,
        );
    }

    /**
     * Joins to the members, as `a`, what the archive holds for each over the window; nothing for a member without any
     * archived day.
     */
    private function joinArchive(QueryBuilder $members, HostId $hostId, ArchiveWindow $window): void
    {
        $archive = $this->connection->createQueryBuilder()
            ->select('las.service_id', ...ArchiveSql::aggregates(ResourceTypeEnum::Service, 'las'))
            ->from($this->sql->realTimeTable(ArchiveSql::SERVICE_ARCHIVE), 'las')
            ->where('las.host_id = :archive_hostId')
            ->setParameter('archive_hostId', $hostId->value, ParameterType::INTEGER)
            ->groupBy('las.service_id');
        if ($window->isEmpty()) {
            // no reporting day: nothing archived counts
            $archive->andWhere('1 = 0');
        } else {
            $this->sql->applyWindow($archive, 'las', $window);
        }

        $members->leftJoin('s', '(' . $archive->getSQL() . ')', 'a', 'a.service_id = s.service_id');
        ArchiveSql::copyParameters($archive, $members);
    }

    /**
     * The enabled services of the host that the scope grants, selecting nothing yet.
     *
     * @param AccessScope<AccessGroupId> $scope
     */
    private function enabledServicesOf(HostId $hostId, AccessScope $scope, ?string $name): QueryBuilder
    {
        $queryBuilder = $this->servicesOf($hostId, $scope, 'members')->andWhere("s.service_activate = '1'");
        if ($name !== null) {
            $queryBuilder->andWhere('s.service_description LIKE :members_name')->setParameter('members_name', ArchiveSql::contains($name));
        }

        return $queryBuilder;
    }

    /**
     * The services of the host, linked to it or to one of its host groups, that the scope grants, selecting nothing
     * yet: `s` the service, `h` the host.
     *
     * @param AccessScope<AccessGroupId> $scope
     */
    private function servicesOf(HostId $hostId, AccessScope $scope, string $prefix): QueryBuilder
    {
        $queryBuilder = $this->connection->createQueryBuilder()
            ->from('service', 's')
            ->innerJoin('s', 'host', 'h', "h.host_id = :{$prefix}_hostId AND h.host_register = '1'")
            ->where("s.service_register = '1'")
            ->andWhere(
                'EXISTS (SELECT 1 FROM host_service_relation hsr WHERE hsr.service_service_id = s.service_id AND hsr.host_host_id = h.host_id)
                OR EXISTS (
                    SELECT 1 FROM host_service_relation hsr
                    INNER JOIN hostgroup_relation hgr ON hgr.hostgroup_hg_id = hsr.hostgroup_hg_id
                    WHERE hsr.service_service_id = s.service_id AND hgr.host_host_id = h.host_id
                )',
            )
            ->setParameter("{$prefix}_hostId", $hostId->value, ParameterType::INTEGER);
        $this->sql->applyServiceAccess($queryBuilder, 'h.host_id', 's.service_id', $scope, "{$prefix}_acl");

        return $queryBuilder;
    }
}
