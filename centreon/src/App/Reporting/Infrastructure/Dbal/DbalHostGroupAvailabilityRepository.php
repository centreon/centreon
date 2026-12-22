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
 */
final readonly class DbalHostGroupAvailabilityRepository extends DbalRepository implements HostGroupAvailabilityRepository
{
    use MemberListingTrait;

    /**
     * @param TransformerInterface<ArchiveRowTypeAlias, HostArchive> $hostArchiveTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        private ArchiveSql $sql,
        private AccessScopeResolver $accessScopes,
        private ArchiveReader $archive,
        #[Autowire(service: HostArchiveTransformer::class)]
        private TransformerInterface $hostArchiveTransformer,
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

        return $this->archive->average($members, ResourceTypeEnum::Host, $duration);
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
        $listing->select('h.host_id', 'h.host_name');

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
        if ($scope->allowsNothing()) {
            return new Collection([], DailyArchive::class);
        }

        $members = $this->members($hostGroupId, $scope, null, 'member')->select('h.host_id');

        return $this->archive->days(
            ResourceTypeEnum::Host,
            $window,
            static function (QueryBuilder $archive) use ($members): void {
                $archive->andWhere('la.host_id IN (' . $members->getSQL() . ')');
                ArchiveSql::copyParameters($members, $archive);
            },
            'AVG',
        );
    }

    private function joinArchive(QueryBuilder $members, HostGroupId $hostGroupId, ArchiveWindow $window): void
    {
        $this->archive->joinTo(
            $members,
            'h',
            ['host_id' => 'h.host_id'],
            ResourceTypeEnum::Host,
            $window,
            static fn (QueryBuilder $archive): QueryBuilder => $archive
                ->andWhere('la.host_id IN (SELECT hgr_a.host_host_id FROM hostgroup_relation hgr_a WHERE hgr_a.hostgroup_hg_id = :archive_hostGroupId)')
                ->setParameter('archive_hostGroupId', $hostGroupId->value, ParameterType::INTEGER),
        );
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
