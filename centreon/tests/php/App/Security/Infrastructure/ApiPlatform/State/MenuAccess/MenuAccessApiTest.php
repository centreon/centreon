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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\MenuAccess;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup\AccessGroupApiTestCase;
use Webmozart\Assert\Assert;

final class MenuAccessApiTest extends AccessGroupApiTestCase
{
    protected const URI = '/api/administration/menu_accesses';

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_ACL_MENUS_ACCESS_R[W] (www/install/insertTopology.sql)
    protected const TOPOLOGY_PAGES = [5, 502, 50201];

    public function testItListsTheMenuAccesses(): void
    {
        $first = $this->insertMenuAccess('beta', ['acl_topo_alias' => "x{$this->tag}"]);
        $this->insertMenuAccess('alpha', ['acl_topo_activate' => '0']);
        $this->link('acl_group_topology_relations', 'acl_topology_id', $first, $this->insertGroup('ops'));
        $this->link('acl_group_topology_relations', 'acl_topology_id', $first, $this->insertGroup('rule', ['cloud_specific' => 1]));
        $this->login();

        self::assertSame(["alpha-{$this->tag}", "beta-{$this->tag}"], $this->listNames(['search' => $this->tag]));
        self::assertSame(["beta-{$this->tag}", "alpha-{$this->tag}"], $this->listNames(['search' => $this->tag, 'sort' => ['name' => 'desc']]));
        self::assertSame(["alpha-{$this->tag}"], $this->listNames(['search' => $this->tag, 'activated' => 'false']));
        self::assertSame(["beta-{$this->tag}"], $this->listNames(['search' => "x{$this->tag}"]));
        self::assertSame([], $this->listNames(['search' => "%{$this->tag}"]));

        $body = $this->request('GET', self::URI, ['headers' => ['accept' => 'application/ld+json'], 'query' => ['search' => $this->tag, 'itemsPerPage' => 1, 'page' => 2]])->toArray();
        self::assertSame(2, $body['totalItems']);
        Assert::isArray($body['member']);
        Assert::isArray($body['member'][0]);
        self::assertSame([$first, 1], [$body['member'][0]['id'], $body['member'][0]['access_groups_count']]);
    }

    public function testItCreatesAMenuAccess(): void
    {
        $groupId = $this->insertGroup('ops');
        [$home, $page] = [$this->pageId(5), $this->pageId(504)];
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => [
            'name' => "  Équipe {$this->tag} ",
            'alias' => ' Nuit ',
            'comment' => "Deux\nlignes",
            'access_group_ids' => [$groupId, $groupId],
            'pages' => [['id' => $page, 'right' => 'read_only'], ['id' => $home, 'right' => 'read_write']],
        ]])->toArray();

        self::assertResponseStatusCodeSame(201);
        $id = $body['id'];
        Assert::integer($id);
        $rights = [$home => 'read_write', $page => 'read_only'];
        ksort($rights);
        $expected = [
            'id' => $id,
            'name' => "Équipe {$this->tag}",
            'alias' => 'Nuit',
            'comment' => "Deux\nlignes",
            'activated' => true,
            'access_groups' => [['id' => $groupId, 'name' => "ops-{$this->tag}"]],
            'pages' => array_map(static fn (int $pageId, string $right): array => ['id' => $pageId, 'right' => $right], array_keys($rights), $rights),
        ];
        self::assertEquals($expected, $body);
        self::assertEquals($expected, $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray());
        self::assertSame(1, $this->countRows('acl_topology_relations', ['acl_topo_id' => $id, 'topology_topology_id' => $home, 'access_right' => self::ACL_ACCESS_READ_WRITE]));
        self::assertSame(1, $this->countRows('acl_topology_relations', ['acl_topo_id' => $id, 'topology_topology_id' => $page, 'access_right' => self::ACL_ACCESS_READ_ONLY]));
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'menu access', 'object_id' => $id, 'action_type' => 'a']));
    }

    public function testANameIsTakenWhateverItsCase(): void
    {
        $this->insertMenuAccess('ops');
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "OPS-{$this->tag}"]]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testAPatchChangesOnlyWhatItIsGivenAndRefreshesTheSessions(): void
    {
        $leavingId = $this->insertContact('leaving');
        $joiningId = $this->insertContact('joining');
        $otherId = $this->insertContact('other');
        $oldGroup = $this->insertGroup('old');
        $newGroup = $this->insertGroup('new');
        $cloudRule = $this->insertGroup('rule', ['cloud_specific' => 1]);
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $leavingId, $oldGroup);
        $contactGroupId = $this->insert('contactgroup', ['cg_name' => "cg-{$this->tag}"]);
        $this->connection->insert('contactgroup_contact_relation', ['contactgroup_cg_id' => $contactGroupId, 'contact_contact_id' => $joiningId]);
        $this->link('acl_group_contactgroups_relations', 'cg_cg_id', $contactGroupId, $newGroup);
        foreach ([$leavingId, $joiningId, $otherId] as $contactId) {
            $this->connection->insert('session', ['session_id' => "s-{$contactId}", 'user_id' => $contactId, 'update_acl' => '0']);
        }
        $id = $this->insertMenuAccess('ops', ['acl_comments' => 'kept']);
        foreach ([$oldGroup, $cloudRule] as $groupId) {
            $this->link('acl_group_topology_relations', 'acl_topology_id', $id, $groupId);
        }
        [$raised, $removed, $added] = [$this->pageId(504), $this->pageId(501), $this->pageId(502)];
        $this->give($id, $raised, self::ACL_ACCESS_READ_ONLY);
        $this->give($id, $removed, self::ACL_ACCESS_READ_WRITE);
        $this->login();

        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [
            'access_group_ids' => [$newGroup],
            'pages' => [['id' => $raised, 'right' => 'read_write'], ['id' => $added, 'right' => 'read_write']],
        ]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(["ops-{$this->tag}", 'kept', [['id' => $newGroup, 'name' => "new-{$this->tag}"]]], [$body['name'], $body['comment'], $body['access_groups']]);
        self::assertSame(1, $this->countRows('acl_group_topology_relations', ['acl_topology_id' => $id, 'acl_group_id' => $cloudRule]), 'the link to a Cloud rule stays');
        self::assertSame(2, $this->countRows('acl_topology_relations', ['acl_topo_id' => $id]));
        self::assertSame(1, $this->countRows('acl_topology_relations', ['acl_topo_id' => $id, 'topology_topology_id' => $raised, 'access_right' => self::ACL_ACCESS_READ_WRITE]));
        self::assertSame(['1', '1', '0'], array_map(fn (int $contactId): mixed => $this->connection->fetchOne('SELECT update_acl FROM session WHERE user_id = ?', [$contactId]), [$leavingId, $joiningId, $otherId]));
    }

    public function testTheWidestOfTwoRightsOnAPageIsReadAndACorrectionReplacesBoth(): void
    {
        $id = $this->insertMenuAccess('ops');
        $page = $this->pageId(504);
        foreach ([0, self::ACL_ACCESS_READ_ONLY, self::ACL_ACCESS_READ_WRITE] as $right) {
            $this->give($id, $page, $right);
        }
        $this->login();

        $body = $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray();
        self::assertSame([['id' => $page, 'right' => 'read_write']], $body['pages']);

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['pages' => [['id' => $page, 'right' => 'read_only']]]]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $this->countRows('acl_topology_relations', ['acl_topo_id' => $id]));
    }

    /**
     * @return iterable<string, array{bool, string, string}>
     */
    public static function provideStatuses(): iterable
    {
        yield 'enable' => [true, '1', 'enable'];

        yield 'disable' => [false, '0', 'disable'];
    }

    #[DataProvider('provideStatuses')]
    public function testItChangesTheStatus(bool $activated, string $stored, string $action): void
    {
        $id = $this->insertMenuAccess('ops', ['acl_topo_activate' => $activated ? '0' : '1']);
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['activated' => $activated]]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $this->countRows('acl_topology', ['acl_topo_id' => $id, 'acl_topo_activate' => $stored]));
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'menu access', 'object_id' => $id, 'action_type' => $action]));
    }

    public function testItDeletesAMenuAccessWithItsLinks(): void
    {
        $id = $this->insertMenuAccess('ops');
        $this->give($id, $this->pageId(5), self::ACL_ACCESS_READ_WRITE);
        $this->login();

        $this->request('DELETE', self::URI . "/{$id}", ['headers' => self::JSON]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->countRows('acl_topology', ['acl_topo_id' => $id]));
        self::assertSame(0, $this->countRows('acl_topology_relations', ['acl_topo_id' => $id]));

        foreach (['GET', 'DELETE'] as $method) {
            $this->request($method, self::URI . "/{$id}", ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testItDuplicatesAMenuAccess(): void
    {
        $id = $this->insertMenuAccess('ops', ['acl_topo_alias' => 'Operators', 'acl_comments' => 'c', 'acl_topo_activate' => '0']);
        $cloudRule = $this->insertGroup('rule', ['cloud_specific' => 1]);
        $this->link('acl_group_topology_relations', 'acl_topology_id', $id, $cloudRule);
        $page = $this->pageId(504);
        $this->give($id, $page, self::ACL_ACCESS_READ_ONLY);
        $this->login();

        $outcomes = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id, 999999], 'nb_duplicates' => 2]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame([204, 204, 404], array_column($outcomes, 'status'));
        $copyId = $this->connection->fetchOne('SELECT acl_topo_id FROM acl_topology WHERE acl_topo_name = ?', ["ops-{$this->tag}_2"]);
        Assert::integerish($copyId);
        $copyId = (int) $copyId;
        self::assertSame(1, $this->countRows('acl_topology', ['acl_topo_id' => $copyId, 'acl_topo_alias' => 'Operators', 'acl_comments' => 'c', 'acl_topo_activate' => '0']));
        self::assertSame(1, $this->countRows('acl_topology_relations', ['acl_topo_id' => $copyId, 'topology_topology_id' => $page, 'access_right' => self::ACL_ACCESS_READ_ONLY]));
        self::assertSame(1, $this->countRows('acl_group_topology_relations', ['acl_topology_id' => $copyId, 'acl_group_id' => $cloudRule]));
    }

    public function testItListsThePagesWithoutThoseOfAMissingFeature(): void
    {
        $this->insert('topology', ['topology_name' => 'Hidden', 'topology_parent' => 502, 'topology_page' => 50290, 'topology_group' => 1, 'topology_feature_flag' => 'no_such_feature']);
        $this->insert('topology', ['topology_name' => 'Under it', 'topology_parent' => 50290, 'topology_page' => 5029001]);
        $this->insert('topology', ['topology_name' => 'Fourth level', 'topology_parent' => 50201, 'topology_page' => 5020101, 'readonly' => '0']);
        $this->login();

        /** @var list<array{id: int, name: string, parent_id?: ?int, section?: ?string, has_read_only_right: bool}> $pages */
        $pages = $this->request('GET', self::URI . '/pages', ['headers' => self::JSON])->toArray();

        $byId = array_column($pages, null, 'id');
        $names = array_column($pages, 'name');
        self::assertNotContains('Hidden', $names);
        self::assertNotContains('Under it', $names);
        self::assertNull($byId[$this->pageId(5)]['parent_id'] ?? null);
        self::assertSame($this->pageId(502), $byId[$this->pageId(50201)]['parent_id'] ?? null);
        self::assertSame('Access List', $byId[$this->pageId(50201)]['section'] ?? null);
        self::assertFalse($byId[$this->pageId(50201)]['has_read_only_right']);
        self::assertTrue($byId[$this->pageId(5020101)]['has_read_only_right']);

        $seen = [];
        foreach ($pages as $page) {
            self::assertTrue(! isset($page['parent_id']) || isset($seen[$page['parent_id']]), 'a parent comes before its children');
            $seen[$page['id']] = true;
        }
    }

    public function testItListsTheAccessGroupsToLink(): void
    {
        $id = $this->insertGroup('ops');
        $this->insertGroup('rule', ['cloud_specific' => 1]);
        $this->login();

        $body = $this->request('GET', self::URI . '/access_groups', ['headers' => self::JSON, 'query' => ['name' => ['lk' => $this->tag]]])->toArray();

        self::assertSame([['id' => $id, 'name' => "ops-{$this->tag}"]], $body);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidInputs(): iterable
    {
        yield 'blank name' => [['name' => '  ']];

        yield 'forbidden characters in the name' => [['name' => '<b>ops</b>']];

        yield 'name too long' => [['name' => str_repeat('a', 256)]];

        yield 'forbidden characters in the alias' => [['alias' => '<b>ops</b>']];

        yield 'comment too long' => [['comment' => str_repeat('é', 32768)]];

        yield 'null id' => [['access_group_ids' => [null]]];

        yield 'unknown access group' => [['access_group_ids' => [999999]]];

        yield 'unknown page' => [['pages' => [['id' => 999999, 'right' => 'read_only']]]];

        yield 'page id that is not positive' => [['pages' => [['id' => 0, 'right' => 'read_only']]]];

        yield 'two rights on a page' => [['pages' => [['id' => 1, 'right' => 'read_only'], ['id' => 1, 'right' => 'read_write']]]];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $id = $this->insertMenuAccess('ops');
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "new-{$this->tag}", ...$input]]);
        self::assertResponseStatusCodeSame(422);

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => $input]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testItRefusesAnUnknownRight(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "new-{$this->tag}", 'pages' => [['id' => 1, 'right' => 'all']]]]);

        self::assertContains($response->getStatusCode(), [400, 422]);
        self::assertSame(0, $this->countRows('acl_topology', ['acl_topo_name' => "new-{$this->tag}"]));
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI, ['headers' => self::JSON]);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{?int, int, bool}>
     */
    public static function provideAccessRights(): iterable
    {
        yield 'no access to the page' => [null, 403, false];

        yield 'read-only access' => [self::ACL_ACCESS_READ_ONLY, 200, false];

        yield 'read-write access' => [self::ACL_ACCESS_READ_WRITE, 200, true];
    }

    #[DataProvider('provideAccessRights')]
    public function testTheMenuGrantsTheReadsAndTheWrites(?int $accessRight, int $readStatus, bool $canWrite): void
    {
        $id = $this->insertMenuAccess('ops');
        $this->loginAsPageUser($accessRight);

        foreach (['', "/{$id}", '/pages'] as $path) {
            $this->request('GET', self::URI . $path, ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame($readStatus);
        }
        foreach ([
            ['GET', '/access_groups', self::JSON, null, 200],
            ['PATCH', "/{$id}", self::PATCH, ['alias' => 'x'], 200],
            ['POST', '', self::JSON, ['name' => "n-{$this->tag}"], 201],
            ['POST', '/_duplicate', self::JSON, ['ids' => [$id]], 200],
            ['DELETE', "/{$id}", self::JSON, null, 204],
        ] as [$method, $path, $headers, $json, $status]) {
            $this->request($method, self::URI . $path, ['headers' => $headers, ...($json === null ? [] : ['json' => $json])]);
            self::assertResponseStatusCodeSame($canWrite ? $status : 403, "{$method} {$path}");
        }
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function insertMenuAccess(string $name, array $columns = []): int
    {
        return $this->insert('acl_topology', ['acl_topo_name' => "{$name}-{$this->tag}", 'acl_topo_activate' => '1', ...$columns]);
    }

    private function give(int $id, int $pageId, int $right): void
    {
        $this->connection->insert('acl_topology_relations', ['acl_topo_id' => $id, 'topology_topology_id' => $pageId, 'access_right' => $right]);
    }

    private function pageId(int $page): int
    {
        $id = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = ?', [$page]);
        Assert::integerish($id);

        return (int) $id;
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<string>
     */
    private function listNames(array $query): array
    {
        /** @var list<array{name: string}> $members */
        $members = $this->request('GET', self::URI, ['headers' => self::JSON, 'query' => $query])->toArray();

        return array_column($members, 'name');
    }
}
