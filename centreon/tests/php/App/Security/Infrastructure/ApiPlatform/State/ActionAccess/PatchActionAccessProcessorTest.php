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

use PHPUnit\Framework\Attributes\DataProvider;

final class PatchActionAccessProcessorTest extends ActionAccessApiTestCase
{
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

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $id = $this->insertActionAccess('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => $input]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testItKeepsItsOwnNameButTakesNoOther(): void
    {
        $id = $this->insertActionAccess('ops');
        $this->insertActionAccess('taken');
        $this->login();

        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['name' => "OPS-{$this->tag}"]])->toArray();
        self::assertResponseStatusCodeSame(200);
        self::assertSame("OPS-{$this->tag}", $body['name']);

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['name' => "taken-{$this->tag}"]]);
        self::assertResponseStatusCodeSame(409);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideProperties(): iterable
    {
        foreach (['name', 'description', 'activated', 'access_group_ids', 'actions'] as $property) {
            yield $property => [$property];
        }
    }

    #[DataProvider('provideProperties')]
    public function testNoPropertyCanBeNull(string $property): void
    {
        $id = $this->insertActionAccess('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [$property => null]]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAPatchStoresEveryText(): void
    {
        $id = $this->insertActionAccess('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['name' => " Équipe {$this->tag} ", 'description' => ' Nuit ', 'activated' => false]]);
        self::assertResponseStatusCodeSame(200);

        $body = $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray();
        $expected = ['name' => "Équipe {$this->tag}", 'description' => 'Nuit', 'activated' => false];
        self::assertEquals($expected, array_intersect_key($body, $expected));
    }
}
