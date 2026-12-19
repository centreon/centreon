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

use App\Monitoring\Domain\Model\HostGroupHealth\HostColorEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupId;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Repository\Criteria\HostGroupHealthCriteria;
use App\Monitoring\Domain\Repository\HostGroupHealthRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the health of host groups. The host groups come from the configuration, so that a host group without host,
 * which the broker does not tag, is still read. Their hosts and services come from the tables the broker keeps in
 * the real-time database for the Resources Status page: `tags`, `resources_tags` and `resources`.
 *
 * Two scopes apply, as on that page: the host groups the actor's ACL resources grant, then the ACL cache
 * (`centreon_acl`) for each host and each service, checked in SQL. A host or a service the actor may not see is
 * neither listed nor counted.
 *
 * @phpstan-import-type HostGroupHealthSourceTypeAlias from HostGroupHealthTransformer
 * @phpstan-import-type RankedHostRowTypeAlias from HostGroupHealthTransformer
 * @phpstan-import-type ServiceProblemRowTypeAlias from ServiceProblemTransformer
 *
 * @phpstan-type HostGroupRowTypeAlias = array{id: int|string, name: string}
 * @phpstan-type ProblemRowTypeAlias = array{
 *     host_id: int|string,
 *     name: string,
 *     status: int|string,
 *     acknowledged: int|string,
 *     in_downtime: int|string,
 * }
 *
 * It logs, at debug level, who read which host groups, by id: an empty widget can then be told apart from an ACL
 * that grants nothing. This is no failure log, which ADR-0055 keeps out of the repositories: the class is in the
 * PHPStan baseline for it.
 */
final readonly class DbalHostGroupHealthRepository implements HostGroupHealthRepository
{
    private const HOST_GROUP_TAG_TYPE = 1;
    private const HOST_RESOURCE_TYPE = 1;
    private const SERVICE_RESOURCE_TYPE = 0;

    /**
     * @param TransformerInterface<HostGroupHealthSourceTypeAlias, HostGroupHealth> $groupTransformer
     * @param TransformerInterface<ServiceProblemRowTypeAlias, ServiceProblem> $problemTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $realTimeConnection,
        private AccessScopeResolver $accessScopes,
        #[Autowire(service: HostGroupHealthTransformer::class)]
        private TransformerInterface $groupTransformer,
        #[Autowire(service: ServiceProblemTransformer::class)]
        private TransformerInterface $problemTransformer,
        private LoggerInterface $logger,
    ) {
    }

    public function find(HostGroupHealthCriteria $criteria): Collection
    {
        $groupScope = $criteria->accessScope(
            fn (ActingUser $actor): AccessScope => $this->accessScopes->hostGroups($actor)->as(HostGroupId::class),
            HostGroupId::class,
        );
        $aclScope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...), AccessGroupId::class);
        if ($criteria->getHostGroupIds() === [] || $groupScope->allowsNothing() || $aclScope->allowsNothing()) {
            $this->logger->debug('Host group health: the actor may see no host group or no host, nothing is read', [
                'user_id' => $criteria->actor()?->userId->value,
                'requested_host_group_ids' => $criteria->getHostGroupIds(),
            ]);

            return new Collection([], HostGroupHealth::class);
        }

        $names = $this->findGroupNames($criteria->getHostGroupIds(), $groupScope);
        $this->logger->debug('Host group health: read the host groups the actor may see among the requested ones', [
            'user_id' => $criteria->actor()?->userId->value,
            'requested_host_group_ids' => $criteria->getHostGroupIds(),
            'returned_host_group_ids' => array_keys($names),
        ]);
        if ($names === []) {
            return new Collection([], HostGroupHealth::class);
        }

        $hostRowsByGroup = $this->findHostRowsByGroup(
            array_keys($names),
            $criteria->getHostLimit(),
            $criteria->ignoresHandledProblems(),
            $aclScope,
        );

        $hostIds = [];
        foreach ($hostRowsByGroup as $rows) {
            foreach ($rows as $row) {
                $hostIds[(int) $row['host_id']] = (int) $row['host_id'];
            }
        }
        $problemsByHost = $this->findProblems(array_values($hostIds), $aclScope);

        $groups = [];
        foreach ($names as $groupId => $name) {
            $groups[] = $this->groupTransformer->transform([
                'id' => $groupId,
                'name' => $name,
                'hosts' => $hostRowsByGroup[$groupId] ?? [],
                'problems_by_host' => $problemsByHost,
            ]);
        }

        return new Collection($groups, HostGroupHealth::class);
    }

    /**
     * @param list<int> $hostGroupIds
     * @param AccessScope<HostGroupId> $groupScope
     *
     * @return array<int, string> the names of the host groups by id, ordered by name
     */
    private function findGroupNames(array $hostGroupIds, AccessScope $groupScope): array
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('hg.hg_id AS id', 'hg.hg_name AS name')
            ->from('hostgroup', 'hg')
            ->where($qb->expr()->in('hg.hg_id', $qb->createNamedParameter($hostGroupIds, ArrayParameterType::INTEGER)))
            ->orderBy('hg.hg_name')
            ->addOrderBy('hg.hg_id');
        if (! $groupScope->isUnrestricted()) {
            $qb->andWhere($qb->expr()->in('hg.hg_id', $qb->createNamedParameter($groupScope->allowedIdValues(), ArrayParameterType::INTEGER)));
        }

        /** @var list<HostGroupRowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();
        $names = [];
        foreach ($rows as $row) {
            $names[(int) $row['id']] = $row['name'];
        }

        return $names;
    }

    /**
     * Ranked by colour, the most severe first, as the API description sets it out, so that a host `$hostLimit`
     * leaves out is never of a more severe colour than a host listed.
     *
     * @param list<int> $hostGroupIds
     * @param AccessScope<AccessGroupId> $aclScope
     *
     * @return array<int, non-empty-list<RankedHostRowTypeAlias>> by host group id
     */
    private function findHostRowsByGroup(array $hostGroupIds, int $hostLimit, bool $ignoreHandledProblems, AccessScope $aclScope): array
    {
        $rank = array_flip(array_map(static fn (HostColorEnum $color): string => $color->value, HostHealthTransformer::COLOR_RANKS));

        // every parameter is bound on $qb, which runs the query: the subqueries only lend it their SQL
        $qb = $this->realTimeConnection->createQueryBuilder();
        $hostType = $qb->createNamedParameter(self::HOST_RESOURCE_TYPE, ParameterType::INTEGER);
        $serviceType = $qb->createNamedParameter(self::SERVICE_RESOURCE_TYPE, ParameterType::INTEGER);
        $serviceAcl = $this->serviceAclCondition($qb, $aclScope);
        $unhandled = 's.acknowledged = 0 AND s.in_downtime = 0';
        $handled = '(s.acknowledged = 1 OR s.in_downtime = 1)';
        $groupType = $qb->createNamedParameter(self::HOST_GROUP_TAG_TYPE, ParameterType::INTEGER);
        $groupIds = $qb->createNamedParameter($hostGroupIds, ArrayParameterType::INTEGER);

        // the visible hosts of the requested groups, once each, to aggregate only their services
        $groupHosts = $this->realTimeConnection->createQueryBuilder();
        $groupHosts->select('DISTINCT gh.id')
            ->from('tags', 'gt')
            ->innerJoin('gt', 'resources_tags', 'grt', 'grt.tag_id = gt.tag_id')
            ->innerJoin('grt', 'resources', 'gh', "gh.resource_id = grt.resource_id AND gh.type = {$hostType} AND gh.enabled = 1 AND gh.is_module = 0")
            ->where("gt.type = {$groupType}")
            ->andWhere("gt.id IN ({$groupIds})");
        $hostAcl = null;
        if (! $aclScope->isUnrestricted()) {
            $hostAcl = sprintf(
                'EXISTS (SELECT 1 FROM centreon_acl acl WHERE acl.host_id = %%s.id AND acl.group_id IN (%s))',
                $qb->createNamedParameter($aclScope->allowedIdValues(), ArrayParameterType::INTEGER),
            );
            $groupHosts->andWhere(sprintf($hostAcl, 'gh'));
        }

        // the counts of the visible services of each host, aggregated once per host before joining the hosts
        $services = $this->realTimeConnection->createQueryBuilder();
        $services->select(
            's.parent_id',
            'COUNT(*) AS service_count',
            'SUM(CASE WHEN s.status = 0 THEN 1 ELSE 0 END) AS ok_count',
            'SUM(CASE WHEN s.status = 4 OR s.status IS NULL THEN 1 ELSE 0 END) AS pending_count',
            "SUM(CASE WHEN s.status = 1 AND {$unhandled} THEN 1 ELSE 0 END) AS warning_unhandled",
            "SUM(CASE WHEN s.status = 1 AND {$handled} THEN 1 ELSE 0 END) AS warning_handled",
            "SUM(CASE WHEN s.status = 2 AND {$unhandled} THEN 1 ELSE 0 END) AS critical_unhandled",
            "SUM(CASE WHEN s.status = 2 AND {$handled} THEN 1 ELSE 0 END) AS critical_handled",
            "SUM(CASE WHEN s.status = 3 AND {$unhandled} THEN 1 ELSE 0 END) AS unknown_unhandled",
            "SUM(CASE WHEN s.status = 3 AND {$handled} THEN 1 ELSE 0 END) AS unknown_handled",
        )
            ->from('(' . $groupHosts->getSQL() . ')', 'vh')
            ->innerJoin('vh', 'resources', 's', "s.parent_id = vh.id AND s.type = {$serviceType} AND s.enabled = 1 AND s.is_module = 0")
            ->groupBy('s.parent_id');
        if ($serviceAcl !== null) {
            $services->where($serviceAcl);
        }

        $counts = ['service_count', 'ok_count', 'pending_count', 'warning_unhandled', 'warning_handled', 'critical_unhandled',
            'critical_handled', 'unknown_unhandled', 'unknown_handled'];
        $aggregated = $this->realTimeConnection->createQueryBuilder();
        $aggregated->select(
            't.id AS host_group_id',
            'h.id AS host_id',
            'h.name',
            'h.status',
            'h.acknowledged',
            'h.in_downtime',
            ...array_map(static fn (string $count): string => "COALESCE(sc.{$count}, 0) AS {$count}", $counts),
        )
            ->from('tags', 't')
            ->innerJoin('t', 'resources_tags', 'rt', 'rt.tag_id = t.tag_id')
            ->innerJoin('rt', 'resources', 'h', "h.resource_id = rt.resource_id AND h.type = {$hostType} AND h.enabled = 1 AND h.is_module = 0")
            ->innerJoin('h', 'instances', 'i', 'i.instance_id = h.poller_id')
            ->leftJoin('h', '(' . $services->getSQL() . ')', 'sc', 'sc.parent_id = h.id')
            ->where("t.type = {$groupType}")
            ->andWhere("t.id IN ({$groupIds})");
        if ($hostAcl !== null) {
            $aggregated->andWhere(sprintf($hostAcl, 'h'));
        }

        // the problems that count in the colour
        $counted = static fn (string $status): string => $ignoreHandledProblems
            ? "agg.{$status}_unhandled"
            : "(agg.{$status}_unhandled + agg.{$status}_handled)";
        $isHostDown = $ignoreHandledProblems
            ? 'agg.status IN (1, 2) AND agg.acknowledged = 0 AND agg.in_downtime = 0'
            : 'agg.status IN (1, 2)';
        $classified = $this->realTimeConnection->createQueryBuilder();
        $classified->select(
            'agg.*',
            "CASE WHEN {$isHostDown} THEN 1 ELSE 0 END AS is_host_down",
            sprintf('%s + %s + %s AS affected_services', $counted('critical'), $counted('warning'), $counted('unknown')),
            sprintf(
                'CASE WHEN %s THEN %d WHEN %s > 0 THEN %d WHEN %s > 0 THEN %d WHEN %s > 0 THEN %d'
                    . ' WHEN agg.status IS NULL OR agg.status = 4 THEN %d ELSE %d END AS severity',
                $isHostDown,
                $rank['critical'],
                $counted('critical'),
                $rank['critical'],
                $counted('warning'),
                $rank['warning'],
                $counted('unknown'),
                $rank['unknown'],
                $rank['pending'],
                $rank['ok'],
            ),
        )
            ->from('(' . $aggregated->getSQL() . ')', 'agg');

        $perGroup = 'OVER per_group';
        $ranked = $this->realTimeConnection->createQueryBuilder();
        $ranked->select(
            'c.*',
            'ROW_NUMBER() OVER (PARTITION BY c.host_group_id ORDER BY c.severity DESC, c.is_host_down DESC,'
                . ' COALESCE(c.affected_services / NULLIF(c.service_count, 0), 0) DESC, c.affected_services DESC,'
                . ' c.name ASC, c.host_id ASC) AS position',
            sprintf('SUM(CASE WHEN c.severity = %d THEN 1 ELSE 0 END) %s AS critical_hosts', $rank['critical'], $perGroup),
            sprintf('SUM(CASE WHEN c.severity = %d THEN 1 ELSE 0 END) %s AS warning_hosts', $rank['warning'], $perGroup),
            sprintf('SUM(CASE WHEN c.severity = %d THEN 1 ELSE 0 END) %s AS unknown_hosts', $rank['unknown'], $perGroup),
            sprintf('SUM(CASE WHEN c.severity = %d THEN 1 ELSE 0 END) %s AS pending_hosts', $rank['pending'], $perGroup),
            sprintf('SUM(CASE WHEN c.severity = %d THEN 1 ELSE 0 END) %s AS ok_hosts', $rank['ok'], $perGroup),
        )
            ->from('(' . $classified->getSQL() . ')', 'c');

        // one named window, so that the five counts share one pass over each group
        $qb->select('ranked.*')
            ->from('(' . $ranked->getSQL() . ' WINDOW per_group AS (PARTITION BY c.host_group_id))', 'ranked')
            ->where($qb->expr()->lte('ranked.position', $qb->createNamedParameter($hostLimit, ParameterType::INTEGER)))
            ->orderBy('ranked.host_group_id')
            ->addOrderBy('ranked.position');

        /** @var list<RankedHostRowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();
        $rowsByGroup = [];
        foreach ($rows as $row) {
            $rowsByGroup[(int) $row['host_group_id']][] = $row;
        }

        return $rowsByGroup;
    }

    /**
     * The first visible services in problem of each host, the most severe first, an unhandled problem before a
     * handled one of the same status, then by name.
     *
     * @param list<int> $hostIds
     * @param AccessScope<AccessGroupId> $aclScope
     *
     * @return array<int, list<ServiceProblem>> by host id
     */
    private function findProblems(array $hostIds, AccessScope $aclScope): array
    {
        if ($hostIds === []) {
            return [];
        }

        $qb = $this->realTimeConnection->createQueryBuilder();
        $problemStatuses = array_keys(ServiceProblemTransformer::PROBLEM_STATUSES);

        $ranked = $this->realTimeConnection->createQueryBuilder();
        $ranked->select(
            's.parent_id AS host_id',
            's.name',
            's.status',
            's.acknowledged',
            's.in_downtime',
            'ROW_NUMBER() OVER (PARTITION BY s.parent_id ORDER BY'
                . ' CASE s.status WHEN 2 THEN 3 WHEN 1 THEN 2 ELSE 1 END DESC,'
                . ' CASE WHEN s.acknowledged = 0 AND s.in_downtime = 0 THEN 0 ELSE 1 END ASC,'
                . ' s.name ASC, s.id ASC) AS position',
        )
            ->from('resources', 's')
            ->where($qb->expr()->eq('s.type', $qb->createNamedParameter(self::SERVICE_RESOURCE_TYPE, ParameterType::INTEGER)))
            ->andWhere('s.enabled = 1 AND s.is_module = 0')
            ->andWhere($qb->expr()->in('s.status', $qb->createNamedParameter($problemStatuses, ArrayParameterType::INTEGER)))
            ->andWhere($qb->expr()->in('s.parent_id', $qb->createNamedParameter($hostIds, ArrayParameterType::INTEGER)));
        // the ACL applies before the ranking: a hidden service never takes the place of a visible one
        if (($serviceAcl = $this->serviceAclCondition($qb, $aclScope)) !== null) {
            $ranked->andWhere($serviceAcl);
        }

        $qb->select('problem.host_id', 'problem.name', 'problem.status', 'problem.acknowledged', 'problem.in_downtime')
            ->from('(' . $ranked->getSQL() . ')', 'problem')
            ->where($qb->expr()->lte('problem.position', $qb->createNamedParameter(HostHealth::MAX_LISTED_PROBLEMS, ParameterType::INTEGER)))
            ->orderBy('problem.host_id')
            ->addOrderBy('problem.position');

        /** @var list<ProblemRowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $problems = [];
        foreach ($rows as $row) {
            $problems[(int) $row['host_id']][] = $this->problemTransformer->transform($row);
        }

        return $problems;
    }

    /**
     * The condition on the service `s` that one of the scope's Access Groups is granted the service in the ACL
     * cache, as the Resources Status page checks it; none for an unrestricted scope.
     *
     * @param AccessScope<AccessGroupId> $scope
     */
    private function serviceAclCondition(QueryBuilder $qb, AccessScope $scope): ?string
    {
        if ($scope->isUnrestricted()) {
            return null;
        }

        return sprintf(
            'EXISTS (SELECT 1 FROM centreon_acl acl WHERE acl.host_id = s.parent_id AND acl.service_id = s.id AND acl.group_id IN (%s))',
            $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER),
        );
    }
}
