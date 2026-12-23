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

final class PatchMenuAccessProcessorTest extends MenuAccessApiTestCase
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

        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['pages' => [['id' => $page, 'right' => 'read_only']]]])->toArray();
        self::assertResponseStatusCodeSame(200);
        self::assertSame([['id' => $page, 'right' => 'read_only']], $body['pages']);
        self::assertSame(1, $this->countRows('acl_topology_relations', ['acl_topo_id' => $id]));
        self::assertSame(1, $this->countRows('acl_topology_relations', ['acl_topo_id' => $id, 'access_right' => self::ACL_ACCESS_READ_ONLY]));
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

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $id = $this->insertMenuAccess('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => $input]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testItKeepsItsOwnNameButTakesNoOther(): void
    {
        $id = $this->insertMenuAccess('ops');
        $this->insertMenuAccess('taken');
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
        foreach (['name', 'alias', 'comment', 'activated', 'access_group_ids', 'pages'] as $property) {
            yield $property => [$property];
        }
    }

    #[DataProvider('provideProperties')]
    public function testNoPropertyCanBeNull(string $property): void
    {
        $id = $this->insertMenuAccess('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [$property => null]]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAPatchStoresEveryText(): void
    {
        $id = $this->insertMenuAccess('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['name' => " Équipe {$this->tag} ", 'alias' => ' Nuit ', 'comment' => "Jour\n<3", 'activated' => false]]);
        self::assertResponseStatusCodeSame(200);

        $body = $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray();
        $expected = ['name' => "Équipe {$this->tag}", 'alias' => 'Nuit', 'comment' => "Jour\n<3", 'activated' => false];
        self::assertEquals($expected, array_intersect_key($body, $expected));
    }

    public function testTheTextsOlderVersionsStoredEncodedAreReadAndKept(): void
    {
        $stored = ['acl_topo_name' => "&Eacute;quipe R&amp;D {$this->tag}", 'acl_topo_alias' => "L&#039;&eacute;quipe {$this->tag}"];
        $id = $this->insert('acl_topology', [...$stored, 'acl_topo_activate' => '1']);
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
        self::assertSame(1, $this->countRows('acl_topology', ['acl_topo_id' => $id, ...$stored, 'acl_topo_activate' => '0']));

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => $texts]);
        self::assertResponseStatusCodeSame(409);
    }
}
