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

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Availability\ServiceArchive;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Model\Resource\ReportedServiceGroup;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Reporting\Domain\Repository\ServiceGroupAvailabilityRepository;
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
 * The members of a service group are the (host, service) pairs the real-time database resolves for it, through host
 * groups and templates included, as on the legacy pages. A restricted user reports on the service groups their ACL
 * resources grant, and in them on the pairs the real-time ACL cache grants them only: the other members are neither
 * listed nor counted, nor averaged.
 *
 * @phpstan-import-type ArchiveRowTypeAlias from ArchiveTotalsTransformer
 */
final readonly class DbalServiceGroupAvailabilityRepository extends DbalRepository implements ServiceGroupAvailabilityRepository
{
    use MemberListingTrait;

    /**
     * @param TransformerInterface<ArchiveRowTypeAlias, ServiceArchive> $serviceArchiveTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        private ArchiveSql $sql,
        private AccessScopeResolver $accessScopes,
        private ArchiveReader $archive,
        #[Autowire(service: ServiceArchiveTransformer::class)]
        private TransformerInterface $serviceArchiveTransformer,
    ) {
    }

    public function findServiceGroup(ServiceGroupId $serviceGroupId, ActingUser $actor): ?ReportedServiceGroup
    {
        $scope = $this->accessScopes->serviceGroups($actor);
        if (! $scope->allows($serviceGroupId)) {
            return null;
        }

        /** @var array{sg_id: int|string, sg_name: string}|false $row */
        $row = $this->connection->createQueryBuilder()
            ->select('sg.sg_id', 'sg.sg_name')
            ->from('servicegroup', 'sg')
            ->where('sg.sg_id = :serviceGroupId')
            ->andWhere("sg.sg_activate = '1'")
            ->setParameter('serviceGroupId', $serviceGroupId->value, ParameterType::INTEGER)
            ->executeQuery()
            ->fetchAssociative();

        return $row === false ? null : new ReportedServiceGroup(new ServiceGroupId((int) $row['sg_id']), $row['sg_name']);
    }

    public function getMembersArchive(ServiceGroupId $serviceGroupId, ActingUser $actor, ArchiveWindow $window, ReportingDuration $duration): MembersArchive
    {
        $scope = $this->accessScopes->serviceAccessGroups($actor);
        if ($scope->allowsNothing()) {
            return MembersArchive::none(ResourceTypeEnum::Service);
        }

        $members = $this->members($serviceGroupId, $scope, null);
        $this->joinArchive($members, $serviceGroupId, $window);

        return $this->archive->average($members, ResourceTypeEnum::Service, $duration);
    }

    public function findMembers(ServiceGroupId $serviceGroupId, AvailabilityMemberCriteria $criteria): Collection|Paginator
    {
        Assert::same($criteria->type, ResourceTypeEnum::Service);
        $scope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...));
        if ($scope->allowsNothing()) {
            return $this->noMember($criteria, ServiceArchive::class);
        }

        $listing = $this->members($serviceGroupId, $scope, $criteria->getName());
        $counting = $this->members($serviceGroupId, $scope, $criteria->getName());

        $this->joinArchive($listing, $serviceGroupId, $criteria->window);
        $listing->select('s.service_id', 's.service_description AS service_name', 'h.host_id', 'h.host_name');

        return $this->listMembers(
            $listing,
            $counting,
            $criteria,
            ['name' => 's.service_description', 'host_name' => 'h.host_name', 'id' => ['h.host_id', 's.service_id']],
            fn (array $row): ServiceArchive => $this->serviceArchiveTransformer->transform($row),
            ServiceArchive::class,
        );
    }

    public function findDailyArchives(ServiceGroupId $serviceGroupId, ActingUser $actor, ArchiveWindow $window): Collection
    {
        $scope = $this->accessScopes->serviceAccessGroups($actor);
        if ($scope->allowsNothing()) {
            return new Collection([], DailyArchive::class);
        }

        $members = $this->members($serviceGroupId, $scope, null, 'member')
            ->select('1')
            ->andWhere('ssg.host_id = la.host_id')
            ->andWhere('ssg.service_id = la.service_id');

        return $this->archive->days(
            ResourceTypeEnum::Service,
            $window,
            static function (QueryBuilder $archive) use ($members): void {
                $archive->andWhere('EXISTS (' . $members->getSQL() . ')');
                ArchiveSql::copyParameters($members, $archive);
            },
            'AVG',
        );
    }

    private function joinArchive(QueryBuilder $members, ServiceGroupId $serviceGroupId, ArchiveWindow $window): void
    {
        $this->archive->joinTo(
            $members,
            'ssg',
            ['host_id' => 'ssg.host_id', 'service_id' => 'ssg.service_id'],
            ResourceTypeEnum::Service,
            $window,
            fn (QueryBuilder $archive): QueryBuilder => $archive
                ->innerJoin(
                    'la',
                    $this->sql->realTimeTable('services_servicegroups'),
                    'ssg_a',
                    'ssg_a.host_id = la.host_id AND ssg_a.service_id = la.service_id AND ssg_a.servicegroup_id = :archive_serviceGroupId',
                )
                ->setParameter('archive_serviceGroupId', $serviceGroupId->value, ParameterType::INTEGER),
        );
    }

    /**
     * The enabled members of the group on enabled hosts that the scope grants, selecting nothing yet: `ssg` the
     * membership, `s` the service, `h` the host.
     *
     * @param AccessScope<AccessGroupId> $scope
     */
    private function members(ServiceGroupId $serviceGroupId, AccessScope $scope, ?string $name, string $prefix = 'members'): QueryBuilder
    {
        $queryBuilder = $this->connection->createQueryBuilder()
            ->from($this->sql->realTimeTable('services_servicegroups'), 'ssg')
            ->innerJoin('ssg', 'service', 's', "s.service_id = ssg.service_id AND s.service_activate = '1'")
            ->innerJoin('ssg', 'host', 'h', "h.host_id = ssg.host_id AND h.host_activate = '1'")
            ->where("ssg.servicegroup_id = :{$prefix}_serviceGroupId")
            ->setParameter("{$prefix}_serviceGroupId", $serviceGroupId->value, ParameterType::INTEGER);
        $this->sql->applyServiceAccess($queryBuilder, 'h.host_id', 's.service_id', $scope, "{$prefix}_acl");
        if ($name !== null) {
            $queryBuilder->andWhere("s.service_description LIKE :{$prefix}_name")->setParameter("{$prefix}_name", ArchiveSql::contains($name));
        }

        return $queryBuilder;
    }
}
