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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\AccessOverview;

use Doctrine\DBAL\Connection;
use Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup\AccessGroupApiTestCase;
use Webmozart\Assert\Assert;

final class AccessOverviewApiTest extends AccessGroupApiTestCase
{
    protected const URI = '/api/administration/access_overview';
    protected const TOPOLOGY_PAGES = [2, 202, 20201, 5, 502, 50203];

    private Connection $realtime;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var Connection $realtime */
        $realtime = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realtime = $realtime;
    }

    public function testItTellsWhatARuleGivesAndToHowManyUsers(): void
    {
        $ruleId = $this->insertGroup('rule');
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $this->insertContact('direct'), $ruleId);
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $this->insertContact('root', admin: true), $ruleId);
        $this->linkThroughGroup($this->insertContact('member'), $ruleId);
        $this->linkThroughTemplate($this->insertContact('child'), $ruleId);
        $disabled = $this->insertContact('disabled');
        $this->connection->update('contact', ['contact_activate' => '0'], ['contact_id' => $disabled]);
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $disabled, $ruleId);
        $this->givePages($ruleId, [20201 => 2, 50203 => 1]);
        $this->givePages($ruleId, [20201 => 1], isActivated: false);
        $this->giveActions($ruleId, ['generate_cfg', 'top_counter']);
        $this->giveHosts($ruleId, 2);
        $orphan = $this->insertContact('orphan');
        $notified = $this->insertContact('notified');
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $notified, $ruleId);
        $this->connection->executeStatement("UPDATE contact SET contact_oreon = '1' WHERE contact_id != ? AND contact_name LIKE ?", [$notified, "%{$this->tag}"]);

        $this->login();
        $overview = $this->get('');

        $rules = array_column($this->listOf($overview, 'access_rules'), null, 'id');
        self::assertSame([
            'id' => $ruleId,
            'name' => "rule-{$this->tag}",
            'alias' => 'alias',
            'activated' => true,
            'users_count' => 3,
            'hosts_count' => 2,
            'actions_count' => 2,
            'sections' => [
                ['section_id' => 2, 'pages_count' => 1, 'writable_pages_count' => 0],
                ['section_id' => 5, 'pages_count' => 1, 'writable_pages_count' => 1],
            ],
        ], $rules[$ruleId]);
        $rights = array_column($this->listOf($overview, 'sensitive_rights'), null, 'right');
        self::assertSame(['right' => 'deploy_configuration', 'users_count' => 3, 'access_rules_count' => 1], $rights['deploy_configuration']);
        self::assertSame(3, $rights['change_access_rules']['users_count']);
        self::assertSame(0, $rights['change_configuration']['users_count']);
        self::assertContains(
            $overview['users_without_rule_count'] > 10 ? null : $orphan,
            [null, ...array_column($this->listOf($overview, 'users_without_rule'), 'id')],
        );
        self::assertGreaterThanOrEqual(2, $overview['hosts_count']);
        self::assertContains('Monitoring', array_column($this->listOf($overview, 'menu_sections'), 'name'));
    }

    public function testADisabledRuleGivesNothingToItsUsers(): void
    {
        $ruleId = $this->insertGroup('rule', ['acl_group_activate' => '0']);
        $userId = $this->insertContact('user');
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $userId, $ruleId);
        $this->givePages($ruleId, [20201 => 1]);

        $this->login();

        $rules = array_column($this->listOf($this->get(''), 'access_rules'), null, 'id');
        self::assertSame([false, 0], [$rules[$ruleId]['activated'], $rules[$ruleId]['users_count']]);
        $access = $this->get("/users/{$userId}");
        self::assertSame([[], []], [$access['sections'], $access['access_rules']]);
    }

    public function testItAddsUpTheRulesOfAUserAndTellsWhereTheyComeFrom(): void
    {
        $userId = $this->insertContact('user');
        [$first, $second, $third] = [$this->insertGroup('a'), $this->insertGroup('b'), $this->insertGroup('c')];
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $userId, $first);
        $this->linkThroughGroup($userId, $second);
        $this->linkThroughTemplate($userId, $third);
        $this->givePages($first, [20201 => 2]);
        $this->givePages($second, [20201 => 1, 50203 => 2]);
        $this->giveActions($third, ['top_counter']);
        $hosts = $this->giveHosts($first, 2);
        $this->realtime->insert('centreon_acl', ['group_id' => $second, 'host_id' => $hosts[0]]);

        $this->login();

        self::assertSame([
            'id' => $userId,
            'name' => "user-{$this->tag}",
            'is_administrator' => false,
            'hosts_count' => 2,
            'actions_count' => 1,
            'sections' => [
                ['section_id' => 2, 'pages_count' => 1, 'writable_pages_count' => 1],
                ['section_id' => 5, 'pages_count' => 1, 'writable_pages_count' => 0],
            ],
            'access_rules' => [
                ['id' => $first, 'name' => "a-{$this->tag}", 'source' => 'user', 'source_name' => null],
                ['id' => $second, 'name' => "b-{$this->tag}", 'source' => 'contact_group', 'source_name' => "group-{$this->tag}"],
                ['id' => $third, 'name' => "c-{$this->tag}", 'source' => 'contact_template', 'source_name' => "template-{$this->tag}"],
            ],
        ], $this->get("/users/{$userId}"));
    }

    public function testAnAdministratorIsLimitedByNoRule(): void
    {
        $userId = $this->insertContact('root', admin: true);
        $this->login();

        $access = $this->get("/users/{$userId}");

        self::assertSame([true, []], [$access['is_administrator'], $access['access_rules']]);
    }

    public function testItDoesNotFindAContactTemplateNorAMissingUser(): void
    {
        $this->login();

        foreach ([$this->insertContact('template', register: 0), 999999999] as $id) {
            $this->request('GET', self::URI . "/users/{$id}", ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testItIsForAdministratorsWhateverTheMenuAccess(): void
    {
        $this->loginAsPageUser(self::ACL_ACCESS_READ_WRITE);

        foreach (['', '/users/1'] as $path) {
            $this->request('GET', self::URI . $path, ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI, ['headers' => self::JSON]);

        self::assertResponseStatusCodeSame(401);
    }

    private function linkThroughGroup(int $userId, int $ruleId): void
    {
        $groupId = $this->insert('contactgroup', ['cg_name' => "group-{$this->tag}", 'cg_alias' => 'group', 'cg_activate' => '1']);
        $this->connection->insert('contactgroup_contact_relation', ['contactgroup_cg_id' => $groupId, 'contact_contact_id' => $userId]);
        $this->link('acl_group_contactgroups_relations', 'cg_cg_id', $groupId, $ruleId);
    }

    private function linkThroughTemplate(int $userId, int $ruleId): void
    {
        $templateId = $this->insertContact('template', register: 0);
        $this->connection->update('contact', ['contact_template_id' => $templateId], ['contact_id' => $userId]);
        // a loop must not hang the page
        $this->connection->update('contact', ['contact_template_id' => $userId], ['contact_id' => $templateId]);
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $templateId, $ruleId);
    }

    /**
     * @param array<int, int> $pages the access right of each page
     */
    private function givePages(int $ruleId, array $pages, bool $isActivated = true): void
    {
        $menuId = $this->insert('acl_topology', ['acl_topo_name' => 'menu', 'acl_topo_activate' => $isActivated ? '1' : '0']);
        $this->link('acl_group_topology_relations', 'acl_topology_id', $menuId, $ruleId);
        foreach ($pages as $page => $accessRight) {
            $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = ?', [$page]);
            Assert::integerish($topologyId);
            $this->connection->insert('acl_topology_relations', ['topology_topology_id' => (int) $topologyId, 'acl_topo_id' => $menuId, 'access_right' => $accessRight]);
        }
    }

    /**
     * @param list<string> $actions
     */
    private function giveActions(int $ruleId, array $actions): void
    {
        $actionId = $this->insert('acl_actions', ['acl_action_name' => 'actions', 'acl_action_activate' => '1']);
        $this->link('acl_group_actions_relations', 'acl_action_id', $actionId, $ruleId);
        foreach ($actions as $action) {
            $this->connection->insert('acl_actions_rules', ['acl_action_rule_id' => $actionId, 'acl_action_name' => $action]);
        }
    }

    /**
     * @return list<int> the hosts given, among others that are not monitored
     */
    private function giveHosts(int $ruleId, int $count): array
    {
        $firstId = random_int(100_000_000, 200_000_000);
        $this->realtime->executeStatement("INSERT IGNORE INTO instances (instance_id, name) VALUES ({$firstId}, 'poller')");
        $names = [...array_map(static fn (int $index): string => "host {$index}", range(1, $count)), 'disabled', '_Module_Meta'];
        foreach ($names as $index => $name) {
            $this->realtime->insert('hosts', [
                'host_id' => $firstId + $index,
                'name' => $name,
                'instance_id' => $firstId,
                'enabled' => $name === 'disabled' ? 0 : 1,
            ]);
            $this->realtime->insert('centreon_acl', ['group_id' => $ruleId, 'host_id' => $firstId + $index]);
            $this->realtime->insert('centreon_acl', ['group_id' => $ruleId, 'host_id' => $firstId + $index, 'service_id' => 1]);
        }

        return range($firstId, $firstId + $count - 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path): array
    {
        $response = $this->request('GET', self::URI . $path, ['headers' => self::JSON]);
        self::assertResponseStatusCodeSame(200);

        /** @var array<string, mixed> */
        return $response->toArray();
    }

    /**
     * @param array<string, mixed> $overview
     *
     * @return list<array<string, mixed>>
     */
    private function listOf(array $overview, string $key): array
    {
        $members = $overview[$key];
        Assert::isList($members);
        Assert::allIsMap($members);

        return $members;
    }
}
