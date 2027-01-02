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

namespace App\Security\Infrastructure\Dbal;

use App\Security\Domain\Aggregate\AccessOverview\AccessOverview;
use App\Security\Domain\Aggregate\AccessOverview\AccessRuleOverview;
use App\Security\Domain\Aggregate\AccessOverview\AccessSource;
use App\Security\Domain\Aggregate\AccessOverview\GrantedRights;
use App\Security\Domain\Aggregate\AccessOverview\MenuSection;
use App\Security\Domain\Aggregate\AccessOverview\PlatformUser;
use App\Security\Domain\Aggregate\AccessOverview\UserAccess;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Repository\AccessOverviewRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type SectionRowTypeAlias = array{section: int|string, name: string|null, page_count: int|string}
 * @phpstan-type SourceRowTypeAlias = array{
 *   acl_group_id: int|string,
 *   acl_group_name: string|null,
 *   contact_group_name: string|null,
 *   template_name: string|null,
 * }
 */
final readonly class DbalAccessOverviewRepository implements AccessOverviewRepository
{
    private const WRITE = 1;

    // the headings of the menu open nothing
    private const IS_PAGE = "t.topology_page IS NOT NULL AND t.topology_show = '1' AND t.topology_url IS NOT NULL AND t.topology_url != ''";

    // an account for the notifications only needs no right
    private const IS_USER = "c.contact_register = '1' AND c.contact_activate = '1'
        AND (c.contact_oreon = '1' OR c.reach_api = 1 OR c.reach_api_rt = 1)";

    // the poller modules are stored as hosts
    private const IS_MONITORED_HOST = "h.enabled = 1 AND h.name NOT LIKE '\\_Module\\_%'";

    /**
     * @param TransformerInterface<SectionRowTypeAlias, MenuSection> $sectionTransformer
     * @param TransformerInterface<SourceRowTypeAlias, AccessSource> $sourceTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $realtimeConnection,
        #[Autowire(service: MenuSectionTransformer::class)]
        private TransformerInterface $sectionTransformer,
        #[Autowire(service: AccessSourceTransformer::class)]
        private TransformerInterface $sourceTransformer,
    ) {
    }

    public function find(): AccessOverview
    {
        return new AccessOverview(
            users: $this->findUsers(),
            rules: $this->findRules(),
            sections: $this->findSections(),
            hostCount: $this->countHosts(),
            calculatedAt: $this->findLastCalculation(),
        );
    }

    public function findUserAccess(UserId $userId): ?UserAccess
    {
        /** @var array{contact_name: string|null, contact_admin: int|string|null}|false $user */
        $user = $this->connection->createQueryBuilder()
            ->select('c.contact_name', 'c.contact_admin')
            ->from('contact', 'c')
            ->where('c.contact_id = :id')
            ->andWhere("c.contact_register = '1'")
            ->setParameter('id', $userId->value)
            ->fetchAssociative();

        if ($user === false) {
            return null;
        }

        $name = LegacyText::decode((string) $user['contact_name']);
        if ((bool) $user['contact_admin']) {
            return new UserAccess($userId, $name, true, new GrantedRights(), $this->countHosts(), []);
        }

        $sources = $this->findSources($userId);
        $ruleIds = array_values(array_unique(array_column($sources, 'ruleId')));

        return new UserAccess(
            id: $userId,
            name: $name,
            isAdministrator: false,
            rights: GrantedRights::merge(...array_values($this->findRights($ruleIds))),
            hostCount: $ruleIds === [] ? 0 : $this->countHostsOfAny($ruleIds),
            sources: $sources,
        );
    }

    /**
     * @return list<PlatformUser>
     */
    private function findUsers(): array
    {
        /** @var list<array{contact_id: int|string, contact_name: string|null, contact_admin: int|string|null}> $rows */
        $rows = $this->connection->createQueryBuilder()
            ->select('c.contact_id', 'c.contact_name', 'c.contact_admin')
            ->from('contact', 'c')
            ->where(self::IS_USER)
            ->orderBy('c.contact_name')
            ->addOrderBy('c.contact_id')
            ->fetchAllAssociative();

        $templates = $this->findTemplates();
        $ruleIds = $this->findRuleIdsByContact();

        return array_map(static function (array $row) use ($templates, $ruleIds): PlatformUser {
            $userRuleIds = [];
            foreach (self::withTemplates((int) $row['contact_id'], $templates) as $contactId) {
                $userRuleIds = [...$userRuleIds, ...$ruleIds[$contactId] ?? []];
            }

            return new PlatformUser(
                id: new UserId((int) $row['contact_id']),
                name: LegacyText::decode((string) $row['contact_name']),
                isAdministrator: (bool) $row['contact_admin'],
                ruleIds: array_values(array_unique($userRuleIds)),
            );
        }, $rows);
    }

    /**
     * @return list<AccessRuleOverview>
     */
    private function findRules(): array
    {
        /** @var list<array{acl_group_id: int|string, acl_group_name: string|null, acl_group_alias: string|null, acl_group_activate: string|null}> $rows */
        $rows = $this->connection->createQueryBuilder()
            ->select('g.acl_group_id', 'g.acl_group_name', 'g.acl_group_alias', 'g.acl_group_activate')
            ->from('acl_groups', 'g')
            ->orderBy('g.acl_group_name')
            ->addOrderBy('g.acl_group_id')
            ->fetchAllAssociative();

        $rights = $this->findRights(array_map(static fn (array $row): int => (int) $row['acl_group_id'], $rows));
        $hostCounts = $this->countHostsByRule();

        return array_map(static fn (array $row): AccessRuleOverview => new AccessRuleOverview(
            id: (int) $row['acl_group_id'],
            name: LegacyText::decode((string) $row['acl_group_name']),
            alias: LegacyText::decode((string) $row['acl_group_alias']),
            isActivated: $row['acl_group_activate'] === '1',
            rights: $rights[(int) $row['acl_group_id']] ?? new GrantedRights(),
            hostCount: $hostCounts[(int) $row['acl_group_id']] ?? 0,
        ), $rows);
    }

    /**
     * @return list<MenuSection>
     */
    private function findSections(): array
    {
        /** @var list<SectionRowTypeAlias> $rows */
        $rows = $this->connection->createQueryBuilder()
            ->select('s.topology_page AS section', 's.topology_name AS name', 'COUNT(t.topology_id) AS page_count')
            ->from('topology', 's')
            ->innerJoin('s', 'topology', 't', 'LEFT(t.topology_page, 1) = s.topology_page AND ' . self::IS_PAGE)
            ->where('s.topology_page < 10')
            ->groupBy('s.topology_id', 's.topology_page', 's.topology_name', 's.topology_order')
            ->orderBy('s.topology_order')
            ->fetchAllAssociative();

        return array_map($this->sectionTransformer->transform(...), $rows);
    }

    /**
     * @param list<int> $ruleIds
     *
     * @return array<int, GrantedRights> by rule
     */
    private function findRights(array $ruleIds): array
    {
        if ($ruleIds === []) {
            return [];
        }

        $pages = [];
        /** @var list<array{int|string, int|string, int|string}> $pageRows */
        $pageRows = $this->connection->createQueryBuilder()
            ->select('r.acl_group_id', 't.topology_page', 'MIN(tr.access_right) AS access_right')
            ->from('acl_group_topology_relations', 'r')
            ->innerJoin('r', 'acl_topology', 'a', "a.acl_topo_id = r.acl_topology_id AND a.acl_topo_activate = '1'")
            ->innerJoin('a', 'acl_topology_relations', 'tr', 'tr.acl_topo_id = a.acl_topo_id AND tr.access_right != 0')
            ->innerJoin('tr', 'topology', 't', 't.topology_id = tr.topology_topology_id AND ' . self::IS_PAGE)
            ->where('r.acl_group_id IN (:ids)')
            ->groupBy('r.acl_group_id', 't.topology_page')
            ->setParameter('ids', $ruleIds, ArrayParameterType::INTEGER)
            ->fetchAllNumeric();
        foreach ($pageRows as [$ruleId, $page, $right]) {
            $pages[(int) $ruleId][(int) $page] = (int) $right === self::WRITE;
        }

        $actions = [];
        /** @var list<array{int|string, string}> $actionRows */
        $actionRows = $this->connection->createQueryBuilder()
            ->select('DISTINCT r.acl_group_id', 'ar.acl_action_name')
            ->from('acl_group_actions_relations', 'r')
            ->innerJoin('r', 'acl_actions', 'a', "a.acl_action_id = r.acl_action_id AND a.acl_action_activate = '1'")
            ->innerJoin('a', 'acl_actions_rules', 'ar', 'ar.acl_action_rule_id = a.acl_action_id AND ar.acl_action_name IS NOT NULL')
            ->where('r.acl_group_id IN (:ids)')
            ->setParameter('ids', $ruleIds, ArrayParameterType::INTEGER)
            ->fetchAllNumeric();
        foreach ($actionRows as [$ruleId, $action]) {
            $actions[(int) $ruleId][] = $action;
        }

        $rights = [];
        foreach ($ruleIds as $ruleId) {
            $rights[$ruleId] = new GrantedRights($pages[$ruleId] ?? [], $actions[$ruleId] ?? []);
        }

        return $rights;
    }

    /**
     * @return array<int, list<int>> the enabled rules, by the contact or the template linked to them
     */
    private function findRuleIdsByContact(): array
    {
        /** @var list<array{int|string, int|string}> $rows */
        $rows = $this->connection->fetchAllNumeric(
            "SELECT l.contact_contact_id, l.acl_group_id
            FROM acl_group_contacts_relations l
            INNER JOIN acl_groups g ON g.acl_group_id = l.acl_group_id AND g.acl_group_activate = '1'
            UNION
            SELECT m.contact_contact_id, l.acl_group_id
            FROM acl_group_contactgroups_relations l
            INNER JOIN acl_groups g ON g.acl_group_id = l.acl_group_id AND g.acl_group_activate = '1'
            INNER JOIN contactgroup_contact_relation m ON m.contactgroup_cg_id = l.cg_cg_id",
        );

        $ruleIds = [];
        foreach ($rows as [$contactId, $ruleId]) {
            $ruleIds[(int) $contactId][] = (int) $ruleId;
        }

        return $ruleIds;
    }

    /**
     * @return list<AccessSource>
     */
    private function findSources(UserId $userId): array
    {
        /** @var list<SourceRowTypeAlias> $rows */
        $rows = $this->connection->fetchAllAssociative(
            "SELECT g.acl_group_id, g.acl_group_name, l.contact_group_name,
                IF(c.contact_id = :id, NULL, c.contact_name) AS template_name
            FROM (
                SELECT contact_contact_id, acl_group_id, NULL AS contact_group_name
                FROM acl_group_contacts_relations
                WHERE contact_contact_id IN (:contactIds)
                UNION
                SELECT m.contact_contact_id, r.acl_group_id, cg.cg_name
                FROM acl_group_contactgroups_relations r
                INNER JOIN contactgroup cg ON cg.cg_id = r.cg_cg_id
                INNER JOIN contactgroup_contact_relation m ON m.contactgroup_cg_id = r.cg_cg_id
                WHERE m.contact_contact_id IN (:contactIds)
            ) l
            INNER JOIN acl_groups g ON g.acl_group_id = l.acl_group_id AND g.acl_group_activate = '1'
            INNER JOIN contact c ON c.contact_id = l.contact_contact_id
            ORDER BY g.acl_group_name, g.acl_group_id, l.contact_group_name",
            ['id' => $userId->value, 'contactIds' => self::withTemplates($userId->value, $this->findTemplates())],
            ['contactIds' => ArrayParameterType::INTEGER],
        );

        return array_map($this->sourceTransformer->transform(...), $rows);
    }

    /**
     * @return array<int, int> the template of each contact that has one
     */
    private function findTemplates(): array
    {
        /** @var array<int, int|string> $templates */
        $templates = $this->connection->createQueryBuilder()
            ->select('contact_id', 'contact_template_id')
            ->from('contact')
            ->where('contact_template_id IS NOT NULL')
            ->fetchAllKeyValue();

        return array_map(intval(...), $templates);
    }

    /**
     * @param array<int, int> $templates
     *
     * @return list<int> the contact, then its templates: their rules apply to it
     */
    private static function withTemplates(int $contactId, array $templates): array
    {
        $contactIds = [];
        // a template can lead back to itself
        while ($contactId !== 0 && ! \in_array($contactId, $contactIds, true)) {
            $contactIds[] = $contactId;
            $contactId = $templates[$contactId] ?? 0;
        }

        return $contactIds;
    }

    private function countHosts(): int
    {
        /** @var int|string $count */
        $count = $this->realtimeConnection->createQueryBuilder()
            ->select('COUNT(*)')
            ->from('hosts', 'h')
            ->where(self::IS_MONITORED_HOST)
            ->fetchOne();

        return (int) $count;
    }

    /**
     * @return array<int, int>
     */
    private function countHostsByRule(): array
    {
        // one row per service: the hosts are gathered from the index before they are joined
        /** @var array<int, int|string> $counts */
        $counts = $this->realtimeConnection->createQueryBuilder()
            ->select('a.group_id', 'COUNT(*)')
            ->from('(SELECT group_id, host_id FROM centreon_acl GROUP BY group_id, host_id)', 'a')
            ->innerJoin('a', 'hosts', 'h', 'h.host_id = a.host_id AND ' . self::IS_MONITORED_HOST)
            ->groupBy('a.group_id')
            ->fetchAllKeyValue();

        return array_map(intval(...), $counts);
    }

    /**
     * @param non-empty-list<int> $ruleIds
     */
    private function countHostsOfAny(array $ruleIds): int
    {
        /** @var int|string $count */
        $count = $this->realtimeConnection->createQueryBuilder()
            ->select('COUNT(*)')
            ->from('hosts', 'h')
            ->where(self::IS_MONITORED_HOST)
            ->andWhere('EXISTS (SELECT 1 FROM centreon_acl a WHERE a.host_id = h.host_id AND a.group_id IN (:ids))')
            ->setParameter('ids', $ruleIds, ArrayParameterType::INTEGER)
            ->fetchOne();

        return (int) $count;
    }

    private function findLastCalculation(): ?\DateTimeImmutable
    {
        /** @var int|string|false|null $launchedAt */
        $launchedAt = $this->connection->createQueryBuilder()
            ->select('time_launch')
            ->from('cron_operation')
            ->where("name = 'centAcl.php'")
            ->fetchOne();

        return (int) $launchedAt > 0 ? new \DateTimeImmutable('@' . (int) $launchedAt) : null;
    }
}
