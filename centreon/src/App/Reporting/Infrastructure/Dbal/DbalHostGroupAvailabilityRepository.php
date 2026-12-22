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

use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Availability\HostArchive;
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Model\Resource\ReportedHostGroup;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Reporting\Domain\Repository\HostGroupAvailabilityRepository;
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
 * A restricted user reports on the host groups their ACL resources grant, and in them on the hosts the real-time ACL
 * cache grants them only: the other hosts of the group are neither listed nor counted, nor averaged.
 *
 * @phpstan-import-type ArchiveRowTypeAlias from ArchiveTotalsTransformer
 * @phpstan-import-type ArchiveTotalsToTransformTypeAlias from ArchiveTotalsTransformer
 */
final readonly class DbalHostGroupAvailabilityRepository extends DbalRepository implements HostGroupAvailabilityRepository
{
    use MemberListingTrait;

    /**
     * @param TransformerInterface<ArchiveRowTypeAlias, HostArchive> $hostArchiveTransformer
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, DailyArchive> $dailyArchiveTransformer
     * @param TransformerInterface<ArchiveTotalsToTransformTypeAlias, MembersArchive> $membersArchiveTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        private ArchiveSql $sql,
        private AccessScopeResolver $accessScopes,
        #[Autowire(service: HostArchiveTransformer::class)]
        private TransformerInterface $hostArchiveTransformer,
        #[Autowire(service: DailyArchiveTransformer::class)]
        private TransformerInterface $dailyArchiveTransformer,
        #[Autowire(service: MembersArchiveTransformer::class)]
        private TransformerInterface $membersArchiveTransformer,
    ) {
    }

    public function findHostGroup(HostGroupId $hostGroupId, ActingUser $actor): ?ReportedHostGroup
    {
        $scope = $this->accessScopes->hostGroups($actor);
        if (! $scope->allows($hostGroupId)) {
            return null;
        }

        /** @var array{hg_id: int|string, hg_name: string}|false $row */
        $row = $this->connection->createQueryBuilder()
            ->select('hg.hg_id', 'hg.hg_name')
            ->from('hostgroup', 'hg')
            ->where('hg.hg_id = :hostGroupId')
            ->andWhere("hg.hg_activate = '1'")
            ->setParameter('hostGroupId', $hostGroupId->value, ParameterType::INTEGER)
            ->executeQuery()
            ->fetchAssociative();

        return $row === false ? null : new ReportedHostGroup(new HostGroupId((int) $row['hg_id']), $row['hg_name']);
    }

    public function getMembersArchive(HostGroupId $hostGroupId, ActingUser $actor, ArchiveWindow $window, ReportingDuration $duration): MembersArchive
    {
        $scope = $this->accessScopes->serviceAccessGroups($actor);
        if ($scope->allowsNothing()) {
            return MembersArchive::none(ResourceTypeEnum::Host);
        }

        $members = $this->members($hostGroupId, $scope, null);
        $this->joinArchive($members, $hostGroupId, $window);

        return $this->averageMembers($members, ResourceTypeEnum::Host, $duration, $this->membersArchiveTransformer);
    }

    public function findMembers(HostGroupId $hostGroupId, AvailabilityMemberCriteria $criteria): Collection|Paginator
    {
        Assert::same($criteria->type, ResourceTypeEnum::Host);
        $scope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...));
        if ($scope->allowsNothing()) {
            return $this->noMember($criteria, HostArchive::class);
        }

        $listing = $this->members($hostGroupId, $scope, $criteria->getName());
        $counting = $this->members($hostGroupId, $scope, $criteria->getName());

        $this->joinArchive($listing, $hostGroupId, $criteria->window);
        $listing
            ->addSelect('h.host_id', 'h.host_name', ...ArchiveSql::joinedAggregates(ResourceTypeEnum::Host, 'a'));

        return $this->listMembers(
            $listing,
            $counting,
            $criteria,
            ['name' => 'h.host_name', 'id' => ['h.host_id']],
            fn (array $row): HostArchive => $this->hostArchiveTransformer->transform($row),
            HostArchive::class,
        );
    }

    public function findDailyArchives(HostGroupId $hostGroupId, ActingUser $actor, ArchiveWindow $window): Collection
    {
        $scope = $this->accessScopes->serviceAccessGroups($actor);
        if ($window->isEmpty() || $scope->allowsNothing()) {
            return new Collection([], DailyArchive::class);
        }

        $members = $this->members($hostGroupId, $scope, null, 'member')->select('h.host_id');
        $queryBuilder = $this->connection->createQueryBuilder()
            ->select('lah.date_start', 'lah.date_end', ...ArchiveSql::aggregates(ResourceTypeEnum::Host, 'lah', 'AVG'))
            ->from($this->sql->realTimeTable(ArchiveSql::HOST_ARCHIVE), 'lah')
            ->where('lah.host_id IN (' . $members->getSQL() . ')')
            ->groupBy('lah.date_start', 'lah.date_end')
            ->orderBy('lah.date_start');
        ArchiveSql::copyParameters($members, $queryBuilder);
        $this->sql->applyWindow($queryBuilder, 'lah', $window);

        return new Collection(
            array_map(
                fn (array $row): DailyArchive => $this->dailyArchiveTransformer->transform(['type' => ResourceTypeEnum::Host->value, 'row' => $row]),
                ArchiveSql::fetchRows($queryBuilder),
            ),
            DailyArchive::class,
        );
    }

    /**
     * Joins to the members, as `a`, what the archive holds for each over the window; nothing for a member without any
     * archived day.
     */
    private function joinArchive(QueryBuilder $members, HostGroupId $hostGroupId, ArchiveWindow $window): void
    {
        $archive = $this->connection->createQueryBuilder()
            ->select('lah.host_id', ...ArchiveSql::aggregates(ResourceTypeEnum::Host, 'lah'))
            ->from($this->sql->realTimeTable(ArchiveSql::HOST_ARCHIVE), 'lah')
            ->where('lah.host_id IN (SELECT hgr_a.host_host_id FROM hostgroup_relation hgr_a WHERE hgr_a.hostgroup_hg_id = :archive_hostGroupId)')
            ->setParameter('archive_hostGroupId', $hostGroupId->value, ParameterType::INTEGER)
            ->groupBy('lah.host_id');
        if ($window->isEmpty()) {
            // no reporting day: nothing archived counts
            $archive->andWhere('1 = 0');
        } else {
            $this->sql->applyWindow($archive, 'lah', $window);
        }

        $members->leftJoin('h', '(' . $archive->getSQL() . ')', 'a', 'a.host_id = h.host_id');
        ArchiveSql::copyParameters($archive, $members);
    }

    /**
     * The enabled hosts of the group the scope grants, selecting nothing yet.
     *
     * @param AccessScope<AccessGroupId> $scope
     */
    private function members(HostGroupId $hostGroupId, AccessScope $scope, ?string $name, string $prefix = 'members'): QueryBuilder
    {
        $queryBuilder = $this->connection->createQueryBuilder()
            ->from('host', 'h')
            ->where("h.host_register = '1'")
            ->andWhere("h.host_activate = '1'")
            ->andWhere("EXISTS (SELECT 1 FROM hostgroup_relation hgr WHERE hgr.host_host_id = h.host_id AND hgr.hostgroup_hg_id = :{$prefix}_hostGroupId)")
            ->setParameter("{$prefix}_hostGroupId", $hostGroupId->value, ParameterType::INTEGER);
        $this->sql->applyHostAccess($queryBuilder, 'h.host_id', $scope, "{$prefix}_acl");
        if ($name !== null) {
            $queryBuilder->andWhere("h.host_name LIKE :{$prefix}_name")->setParameter("{$prefix}_name", ArchiveSql::contains($name));
        }

        return $queryBuilder;
    }
}
