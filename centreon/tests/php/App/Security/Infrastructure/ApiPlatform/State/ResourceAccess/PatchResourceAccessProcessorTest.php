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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\ResourceAccess;

use PHPUnit\Framework\Attributes\DataProvider;

final class PatchResourceAccessProcessorTest extends ResourceAccessApiTestCase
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
        $id = $this->insertResourceAccess('ops', ['acl_res_alias' => 'kept']);
        foreach ([$oldGroup, $cloudRule] as $groupId) {
            $this->link('acl_res_group_relations', 'acl_res_id', $id, $groupId);
        }
        [$keptHost, $removedHost, $addedHost] = [$this->insertHost('kept'), $this->insertHost('removed'), $this->insertHost('added')];
        $this->target('acl_resources_host_relations', 'host_host_id', $id, $keptHost, $removedHost);
        $this->connection->executeStatement("UPDATE acl_groups SET acl_group_changed = '0'");
        $this->login();

        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [
            'access_group_ids' => [$newGroup],
            'host_ids' => [$addedHost, $keptHost],
        ]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(["ops-{$this->tag}", 'kept', [['id' => $newGroup, 'name' => "new-{$this->tag}"]]], [$body['name'], $body['description'], $body['access_groups']]);
        self::assertSame([$addedHost, $keptHost], array_column((array) $body['hosts'], 'id'));
        self::assertSame(1, $this->countRows('acl_res_group_relations', ['acl_res_id' => $id, 'acl_group_id' => $cloudRule]), 'the link to a Cloud rule stays');
        self::assertSame([$keptHost, $addedHost], $this->storedTargets('acl_resources_host_relations', 'host_host_id', $id));
        foreach ([$oldGroup, $newGroup] as $groupId) {
            self::assertSame(1, $this->countRows('acl_groups', ['acl_group_id' => $groupId, 'acl_group_changed' => 1]), 'its rights are to compute again');
        }
        self::assertSame(['1', '1', '0'], array_map(fn (int $contactId): mixed => $this->connection->fetchOne('SELECT update_acl FROM session WHERE user_id = ?', [$contactId]), [$leavingId, $joiningId, $otherId]));
    }

    public function testTheHostsTheCronListedAreClearedOnceAllHostsAreNoLongerIncluded(): void
    {
        $id = $this->insertResourceAccess('ops', ['all_hosts' => '1']);
        [$first, $second] = [$this->insertHost('first'), $this->insertHost('second')];
        $this->target('acl_resources_host_relations', 'host_host_id', $id, $first, $second);
        $this->login();

        self::assertSame([], $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray()['hosts']);

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['description' => 'x']]);
        self::assertSame([$first, $second], $this->storedTargets('acl_resources_host_relations', 'host_host_id', $id), 'another change leaves them');

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['all_hosts' => false, 'host_ids' => [$second]]]);
        self::assertSame([$second], $this->storedTargets('acl_resources_host_relations', 'host_host_id', $id));
    }

    public function testTheImageFoldersOfTheSystemAreAlwaysLinkedButNotShown(): void
    {
        $this->connection->executeStatement("DELETE FROM view_img_dir WHERE dir_name = 'ppm'");
        $systemFolder = $this->insert('view_img_dir', ['dir_name' => 'ppm', 'dir_alias' => 'ppm']);
        $folder = $this->insertFolder('folder');
        $id = $this->insertResourceAccess('ops', ['all_image_folders' => 0]);
        $this->login();

        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['image_folder_ids' => [$folder]]])->toArray();

        self::assertSame([$folder], array_column((array) $body['image_folders'], 'id'));
        self::assertContains($systemFolder, $this->storedTargets('acl_resources_image_folder_relations', 'dir_id', $id));

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['image_folder_ids' => [$systemFolder]]]);
        self::assertResponseStatusCodeSame(422);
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
        $id = $this->insertResourceAccess('ops', ['acl_res_activate' => $activated ? '0' : '1']);
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['activated' => $activated]]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $this->countRows('acl_resources', ['acl_res_id' => $id, 'acl_res_activate' => $stored]));
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'resource access', 'object_id' => $id, 'action_type' => $action]));
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $id = $this->insertResourceAccess('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => $input]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testItKeepsItsOwnNameButTakesNoOther(): void
    {
        $id = $this->insertResourceAccess('ops');
        $this->insertResourceAccess('taken');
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
        foreach ([
            'name', 'description', 'comment', 'activated', 'access_group_ids',
            'all_hosts', 'all_host_groups', 'all_service_groups', 'all_image_folders',
            'host_ids', 'host_group_ids', 'excluded_host_ids', 'service_group_ids', 'meta_service_ids', 'image_folder_ids',
            'poller_ids', 'host_category_ids', 'service_category_ids',
        ] as $property) {
            yield $property => [$property];
        }
    }

    #[DataProvider('provideProperties')]
    public function testNoPropertyCanBeNull(string $property): void
    {
        $id = $this->insertResourceAccess('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [$property => null]]);

        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFlags(): iterable
    {
        yield 'hosts' => ['all_hosts', 'all_hosts'];

        yield 'host groups' => ['all_host_groups', 'all_hostgroups'];

        yield 'service groups' => ['all_service_groups', 'all_servicegroups'];

        yield 'image folders' => ['all_image_folders', 'all_image_folders'];
    }

    #[DataProvider('provideFlags')]
    public function testItIncludesAllTheTargetsOfAType(string $property, string $column): void
    {
        $none = ['all_hosts' => '0', 'all_hostgroups' => '0', 'all_servicegroups' => '0', 'all_image_folders' => '0'];
        $id = $this->insertResourceAccess('ops', $none);
        $this->login();

        foreach ([true, false] as $flag) {
            $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [$property => $flag]])->toArray();

            self::assertSame($flag, $body[$property]);
            self::assertSame(1, $this->countRows('acl_resources', ['acl_res_id' => $id, ...$none, $column => $flag ? '1' : '0']));
        }
    }

    public function testThoseOfCentreonAndOfACloudPlatformAreOutOfReach(): void
    {
        $ids = [$this->insertResourceAccess('locked', ['locked' => 1]), $this->insertResourceAccess('cloud', ['cloud_specific' => 1])];
        $this->login();

        foreach ($ids as $id) {
            foreach ([['GET', self::JSON, null], ['PATCH', self::PATCH, ['activated' => false]], ['DELETE', self::JSON, null]] as [$method, $headers, $json]) {
                $this->request($method, self::URI . "/{$id}", ['headers' => $headers, ...($json === null ? [] : ['json' => $json])]);
                self::assertResponseStatusCodeSame(404, "{$method} {$id}");
            }
            $outcomes = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]])->toArray();
            self::assertSame([404], array_column($outcomes, 'status'));
            self::assertSame(1, $this->countRows('acl_resources', ['acl_res_id' => $id, 'acl_res_activate' => '1']));
        }
    }

    public function testAPatchStoresEveryText(): void
    {
        $id = $this->insertResourceAccess('ops');
        $this->login();

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['name' => " Équipe {$this->tag} ", 'description' => ' Nuit ', 'comment' => "Jour\n<3", 'activated' => false]]);
        self::assertResponseStatusCodeSame(200);

        $body = $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray();
        $expected = ['name' => "Équipe {$this->tag}", 'description' => 'Nuit', 'comment' => "Jour\n<3", 'activated' => false];
        self::assertEquals($expected, array_intersect_key($body, $expected));
    }
}
