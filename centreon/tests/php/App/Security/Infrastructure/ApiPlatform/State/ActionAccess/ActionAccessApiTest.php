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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\ActionAccess;

use App\Security\Domain\Aggregate\AccessActionEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup\AccessGroupApiTestCase;
use Webmozart\Assert\Assert;

final class ActionAccessApiTest extends AccessGroupApiTestCase
{
    protected const URI = '/api/administration/action_accesses';

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_ACL_ACTIONS_ACCESS_R[W] (www/install/insertTopology.sql)
    protected const TOPOLOGY_PAGES = [5, 502, 50204];

    public function testItListsTheActionAccesses(): void
    {
        $first = $this->insertActionAccess('beta', ['acl_action_description' => "x{$this->tag}"]);
        $this->insertActionAccess('alpha', ['acl_action_activate' => '0']);
        $this->link('acl_group_actions_relations', 'acl_action_id', $first, $this->insertGroup('ops'));
        $this->link('acl_group_actions_relations', 'acl_action_id', $first, $this->insertGroup('rule', ['cloud_specific' => 1]));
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

    public function testItCreatesAnActionAccess(): void
    {
        $groupId = $this->insertGroup('ops');
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => [
            'name' => "  Équipe {$this->tag} ",
            'description' => ' Nuit ',
            'access_group_ids' => [$groupId, $groupId],
            'actions' => ['host_comment', 'top_counter', 'host_comment'],
        ]])->toArray();

        self::assertResponseStatusCodeSame(201);
        $id = $body['id'];
        Assert::integer($id);
        $expected = [
            'id' => $id,
            'name' => "Équipe {$this->tag}",
            'description' => 'Nuit',
            'activated' => true,
            'access_groups' => [['id' => $groupId, 'name' => "ops-{$this->tag}"]],
            'actions' => ['top_counter', 'host_comment'],
        ];
        self::assertEquals($expected, $body);
        self::assertEquals($expected, $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray());
        self::assertSame(['host_comment', 'top_counter'], $this->storedActions($id));
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'action access', 'object_id' => $id, 'action_type' => 'a']));
    }

    public function testItReadsANameStoredByLegacyAndRefusesToTakeItAgain(): void
    {
        $id = $this->insert('acl_actions', ['acl_action_name' => "&Eacute;quipe {$this->tag}", 'acl_action_activate' => '1']);
        $this->login();

        self::assertSame("Équipe {$this->tag}", $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray()['name']);

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "Équipe {$this->tag}"]]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testANameIsTakenWhateverItsCase(): void
    {
        $this->insertActionAccess('ops');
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
        $id = $this->insertActionAccess('ops', ['acl_action_description' => 'kept']);
        foreach ([$oldGroup, $cloudRule] as $groupId) {
            $this->link('acl_group_actions_relations', 'acl_action_id', $id, $groupId);
        }
        $this->allow($id, 'top_counter', 'host_comment', 'some_module_action');
        $this->login();

        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [
            'access_group_ids' => [$newGroup],
            'actions' => ['service_comment', 'top_counter'],
        ]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(["ops-{$this->tag}", 'kept', [['id' => $newGroup, 'name' => "new-{$this->tag}"]]], [$body['name'], $body['description'], $body['access_groups']]);
        self::assertSame(1, $this->countRows('acl_group_actions_relations', ['acl_action_id' => $id, 'acl_group_id' => $cloudRule]), 'the link to a Cloud rule stays');
        self::assertSame(['service_comment', 'some_module_action', 'top_counter'], $this->storedActions($id), 'an action the platform does not know stays');
        self::assertSame(['1', '1', '0'], array_map(fn (int $contactId): mixed => $this->connection->fetchOne('SELECT update_acl FROM session WHERE user_id = ?', [$contactId]), [$leavingId, $joiningId, $otherId]));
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
        $id = $this->insertActionAccess('ops', ['acl_action_activate' => $activated ? '0' : '1']);
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['activated' => $activated]]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $this->countRows('acl_actions', ['acl_action_id' => $id, 'acl_action_activate' => $stored]));
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'action access', 'object_id' => $id, 'action_type' => $action]));
    }

    public function testItDeletesAnActionAccessWithItsLinks(): void
    {
        $id = $this->insertActionAccess('ops');
        $this->allow($id, 'top_counter');
        $this->link('acl_group_actions_relations', 'acl_action_id', $id, $this->insertGroup('ops'));
        $this->login();

        $this->request('DELETE', self::URI . "/{$id}", ['headers' => self::JSON]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->countRows('acl_actions', ['acl_action_id' => $id]));
        self::assertSame([], $this->storedActions($id));
        self::assertSame(0, $this->countRows('acl_group_actions_relations', ['acl_action_id' => $id]));

        foreach (['GET', 'DELETE'] as $method) {
            $this->request($method, self::URI . "/{$id}", ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testItDuplicatesAnActionAccess(): void
    {
        $id = $this->insertActionAccess('ops', ['acl_action_description' => 'Operators', 'acl_action_activate' => '0']);
        $cloudRule = $this->insertGroup('rule', ['cloud_specific' => 1]);
        $this->link('acl_group_actions_relations', 'acl_action_id', $id, $cloudRule);
        $this->allow($id, 'top_counter');
        $this->login();

        $outcomes = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id, 999999], 'nb_duplicates' => 2]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame([204, 204, 404], array_column($outcomes, 'status'));
        $copyId = $this->connection->fetchOne('SELECT acl_action_id FROM acl_actions WHERE acl_action_name = ?', ["ops-{$this->tag}_2"]);
        Assert::integerish($copyId);
        $copyId = (int) $copyId;
        self::assertSame(1, $this->countRows('acl_actions', ['acl_action_id' => $copyId, 'acl_action_description' => 'Operators', 'acl_action_activate' => '0']));
        self::assertSame(['top_counter'], $this->storedActions($copyId));
        self::assertSame(1, $this->countRows('acl_group_actions_relations', ['acl_action_id' => $copyId, 'acl_group_id' => $cloudRule]));
    }

    public function testItListsTheActionsOfThePlatform(): void
    {
        $this->login();
        $this->connection->executeStatement("DELETE FROM informations WHERE `key` = 'isRemote'");

        /** @var list<array{id: string, category: string}> $actions */
        $actions = $this->request('GET', self::URI . '/actions', ['headers' => self::JSON])->toArray();
        self::assertSame(['id' => 'top_counter', 'category' => 'global'], $actions[0]);
        self::assertCount(count(AccessActionEnum::cases()), $actions);

        $this->connection->insert('informations', ['`key`' => 'isRemote', '`value`' => 'yes']);

        /** @var list<array{id: string, category: string}> $actions */
        $actions = $this->request('GET', self::URI . '/actions', ['headers' => self::JSON])->toArray();
        self::assertNotContains('host_checks', array_column($actions, 'id'));
        self::assertContains('host_comment', array_column($actions, 'id'));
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

        yield 'forbidden characters in the description' => [['description' => '<b>ops</b>']];

        yield 'null id' => [['access_group_ids' => [null]]];

        yield 'unknown access group' => [['access_group_ids' => [999999]]];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $id = $this->insertActionAccess('ops');
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "new-{$this->tag}", ...$input]]);
        self::assertResponseStatusCodeSame(422);

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => $input]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testItRefusesAnUnknownAction(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "new-{$this->tag}", 'actions' => ['all']]]);

        self::assertContains($response->getStatusCode(), [400, 422]);
        self::assertSame(0, $this->countRows('acl_actions', ['acl_action_name' => "new-{$this->tag}"]));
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
        $id = $this->insertActionAccess('ops');
        $this->loginAsPageUser($accessRight);

        foreach (['', "/{$id}", '/actions'] as $path) {
            $this->request('GET', self::URI . $path, ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame($readStatus);
        }
        foreach ([
            ['GET', '/access_groups', self::JSON, null, 200],
            ['PATCH', "/{$id}", self::PATCH, ['description' => 'x'], 200],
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
    private function insertActionAccess(string $name, array $columns = []): int
    {
        return $this->insert('acl_actions', ['acl_action_name' => "{$name}-{$this->tag}", 'acl_action_activate' => '1', ...$columns]);
    }

    private function allow(int $id, string ...$actions): void
    {
        foreach ($actions as $action) {
            $this->connection->insert('acl_actions_rules', ['acl_action_rule_id' => $id, 'acl_action_name' => $action]);
        }
    }

    /**
     * @return list<mixed> by name
     */
    private function storedActions(int $id): array
    {
        return $this->connection->fetchFirstColumn('SELECT acl_action_name FROM acl_actions_rules WHERE acl_action_rule_id = ? ORDER BY acl_action_name', [$id]);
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
