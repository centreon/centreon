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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup;

use PHPUnit\Framework\Attributes\DataProvider;

final class PatchAccessGroupProcessorTest extends AccessGroupApiTestCase
{
    public function testAPatchChangesOnlyWhatItIsGiven(): void
    {
        $leavingId = $this->insertContact('leaving');
        $joiningId = $this->insertContact('joining');
        $adminId = $this->insertContact('boss', admin: true);
        $otherId = $this->insertContact('other');
        $id = $this->insertGroup('ops', ['acl_group_changed' => 0]);
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $leavingId, $id);
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $adminId, $id);
        $managedId = $this->insert('acl_resources', ['acl_res_name' => 'managed', 'locked' => 1]);
        $this->link('acl_res_group_relations', 'acl_res_id', $managedId, $id);
        $removedId = $this->insert('acl_resources', ['acl_res_name' => 'removed']);
        $this->link('acl_res_group_relations', 'acl_res_id', $removedId, $id);
        foreach ([$leavingId, $joiningId, $otherId] as $contactId) {
            $this->connection->insert('session', ['session_id' => "s-{$contactId}", 'user_id' => $contactId, 'update_acl' => '0']);
        }
        $this->login();

        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['contact_ids' => [$adminId, $joiningId], 'resource_access_ids' => []]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame("ops-{$this->tag}", $body['name']);
        self::assertSame(
            [['id' => $adminId, 'name' => "boss-{$this->tag}", 'is_administrator' => true], ['id' => $joiningId, 'name' => "joining-{$this->tag}", 'is_administrator' => false]],
            $body['contacts'],
        );
        self::assertSame(1, $this->countRows('acl_groups', ['acl_group_id' => $id, 'acl_group_changed' => 1]));
        self::assertSame([], $body['resource_accesses']);
        self::assertSame(0, $this->countRows('acl_res_group_relations', ['acl_group_id' => $id, 'acl_res_id' => $removedId]), 'an empty list removes the links');
        self::assertSame(1, $this->countRows('acl_res_group_relations', ['acl_group_id' => $id, 'acl_res_id' => $managedId]), 'a managed resource access stays linked');
        self::assertSame(1, $this->countRows('session', ['user_id' => $leavingId, 'update_acl' => '1']));
        self::assertSame(1, $this->countRows('session', ['user_id' => $joiningId, 'update_acl' => '1']));
        self::assertSame(1, $this->countRows('session', ['user_id' => $otherId, 'update_acl' => '0']));
    }

    public function testAPatchStoresEveryProperty(): void
    {
        $contactId = $this->insertContact('julia');
        $contactGroupId = $this->insert('contactgroup', ['cg_name' => "supervisors-{$this->tag}"]);
        // Ids of their own per type, so that no list can pass for another.
        $this->insert('acl_actions', ['acl_action_name' => 'other']);
        $menuId = $this->insert('acl_topology', ['acl_topo_name' => "menus-{$this->tag}"]);
        $actionId = $this->insert('acl_actions', ['acl_action_name' => "actions-{$this->tag}"]);
        $resourceId = $this->insert('acl_resources', ['acl_res_name' => "resources-{$this->tag}"]);
        $id = $this->insertGroup('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [
            'name' => "  renamed-{$this->tag} ",
            'alias' => ' Renamed ',
            'activated' => false,
            'contact_ids' => [$contactId],
            'contact_group_ids' => [$contactGroupId],
            'menu_access_ids' => [$menuId],
            'action_access_ids' => [$actionId],
            'resource_access_ids' => [$resourceId],
        ]]);

        self::assertResponseStatusCodeSame(200);
        self::assertEquals(
            [
                'id' => $id,
                'name' => "renamed-{$this->tag}",
                'alias' => 'Renamed',
                'activated' => false,
                'contacts' => [['id' => $contactId, 'name' => "julia-{$this->tag}", 'is_administrator' => false]],
                'contact_groups' => [['id' => $contactGroupId, 'name' => "supervisors-{$this->tag}"]],
                'menu_accesses' => [['id' => $menuId, 'name' => "menus-{$this->tag}"]],
                'action_accesses' => [['id' => $actionId, 'name' => "actions-{$this->tag}"]],
                'resource_accesses' => [['id' => $resourceId, 'name' => "resources-{$this->tag}"]],
                'identity_provider_rules_count' => 0,
            ],
            $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray(),
        );
    }

    /**
     * @return iterable<string, array{bool, string, string, string}>
     */
    public static function provideStatuses(): iterable
    {
        yield 'enable' => [true, '0', '1', 'enable'];

        yield 'disable' => [false, '1', '0', 'disable'];
    }

    #[DataProvider('provideStatuses')]
    public function testAChangeOfStatusHasTheAccessesComputed(bool $activated, string $before, string $after, string $action): void
    {
        $id = $this->insertGroup('ops', ['acl_group_activate' => $before, 'acl_group_changed' => 0]);
        $contactId = $this->insertContact('member');
        $contactGroupId = $this->insert('contactgroup', ['cg_name' => "cg-{$this->tag}"]);
        $this->connection->insert('contactgroup_contact_relation', ['contactgroup_cg_id' => $contactGroupId, 'contact_contact_id' => $contactId]);
        $this->link('acl_group_contactgroups_relations', 'cg_cg_id', $contactGroupId, $id);
        $this->connection->insert('session', ['session_id' => "s-{$contactId}", 'user_id' => $contactId, 'update_acl' => '0']);
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['activated' => $activated]]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $this->countRows('acl_groups', ['acl_group_id' => $id, 'acl_group_activate' => $after, 'acl_group_changed' => 1]));
        self::assertSame(1, $this->countRows('session', ['user_id' => $contactId, 'update_acl' => '1']));
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'access group', 'object_id' => $id, 'action_type' => $action]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function provideInvalidInputs(): iterable
    {
        yield 'blank name' => [['name' => '  '], 422];

        yield 'forbidden characters' => [['name' => '<b>ops</b>'], 422];

        yield 'name too long' => [['name' => str_repeat('a', 256)], 422];

        yield 'blank alias' => [['alias' => ''], 422];

        yield 'forbidden characters in the alias' => [['alias' => '<b>ops</b>'], 422];

        yield 'alias too long' => [['alias' => str_repeat('a', 256)], 422];

        yield 'null name' => [['name' => null], 422];

        yield 'null alias' => [['alias' => null], 422];

        yield 'null status' => [['activated' => null], 422];

        yield 'null list' => [['contact_ids' => null], 422];

        yield 'null id' => [['contact_ids' => [null]], 422];

        yield 'unknown contact' => [['contact_ids' => [999999]], 422];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input, int $status): void
    {
        $id = $this->insertGroup('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => $input]);

        self::assertResponseStatusCodeSame($status);
    }

    public function testItLimitsTheNumberOfLinks(): void
    {
        $id = $this->insertGroup('ops');
        $this->login();

        $response = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['contact_ids' => range(1, 10001)]]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('10000 elements or less', $response->getContent(false));
    }

    public function testAGroupKeepsItsOwnNameButTakesNoOther(): void
    {
        $id = $this->insertGroup('ops');
        $this->insertGroup('taken');
        $this->login();

        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['name' => "OPS-{$this->tag}"]])->toArray();
        self::assertResponseStatusCodeSame(200);
        self::assertSame("OPS-{$this->tag}", $body['name']);

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['name' => "taken-{$this->tag}"]]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testAPatchThatChangesNothingWritesNothing(): void
    {
        $id = $this->insertGroup('ops', ['acl_group_changed' => 0]);
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['activated' => true]]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $this->countRows('acl_groups', ['acl_group_id' => $id, 'acl_group_changed' => 0]));
        self::assertSame(0, $this->countRows('log_action', ['object_type' => 'access group', 'object_id' => $id, 'action_type' => 'enable']));
    }

    public function testTheTextsOlderVersionsStoredEncodedAreReadAndKept(): void
    {
        $stored = ['acl_group_name' => "&Eacute;quipe R&amp;D {$this->tag}", 'acl_group_alias' => "L&#039;&eacute;quipe {$this->tag}"];
        $id = $this->insert('acl_groups', [...$stored, 'acl_group_activate' => '1']);
        $this->login();

        $texts = ['name' => "Équipe R&D {$this->tag}", 'alias' => "L'équipe {$this->tag}"];
        foreach ($texts as $text) {
            $members = $this->request('GET', self::URI, ['headers' => self::JSON, 'query' => ['search' => $text]])->toArray();
            self::assertSame([$id], array_column($members, 'id'), $text);
        }

        // as the form does: every property, though the status only changes
        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [...$texts, 'activated' => false]])->toArray();
        self::assertResponseStatusCodeSame(200);
        self::assertEquals($texts, array_intersect_key($body, $texts));
        self::assertSame(1, $this->countRows('acl_groups', ['acl_group_id' => $id, ...$stored, 'acl_group_activate' => '0']));

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => $texts]);
        self::assertResponseStatusCodeSame(409);
    }
}
