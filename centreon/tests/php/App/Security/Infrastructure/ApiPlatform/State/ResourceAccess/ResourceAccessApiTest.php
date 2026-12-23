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
use Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup\AccessGroupApiTestCase;
use Webmozart\Assert\Assert;

final class ResourceAccessApiTest extends AccessGroupApiTestCase
{
    protected const URI = '/api/administration/resource_accesses';

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_ACL_RESOURCES_ACCESS_R[W] (www/install/insertTopology.sql)
    protected const TOPOLOGY_PAGES = [5, 502, 50202];

    public function testItListsTheResourceAccesses(): void
    {
        $first = $this->insertResourceAccess('beta', ['acl_res_alias' => "x{$this->tag}", 'all_hosts' => '1', 'all_image_folders' => 0]);
        $this->insertResourceAccess('alpha', ['acl_res_activate' => '0']);
        $this->insertResourceAccess('locked', ['locked' => 1]);
        $this->insertResourceAccess('cloud', ['cloud_specific' => 1]);
        $this->link('acl_res_group_relations', 'acl_res_id', $first, $this->insertGroup('ops'));
        $this->link('acl_res_group_relations', 'acl_res_id', $first, $this->insertGroup('rule', ['cloud_specific' => 1]));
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
        self::assertSame([$first, 1, ['hosts']], [$body['member'][0]['id'], $body['member'][0]['access_groups_count'], $body['member'][0]['includes_all']]);
    }

    public function testItCreatesAResourceAccess(): void
    {
        $groupId = $this->insertGroup('ops');
        $hostId = $this->insertHost('host');
        $pollerId = $this->insert('nagios_server', ['name' => "p-{$this->tag}", 'uid' => 1]);
        $folderId = $this->insertFolder('folder');
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => [
            'name' => "  Équipe {$this->tag} ",
            'description' => ' Nuit ',
            'access_group_ids' => [$groupId, $groupId],
            'comment' => "Astreinte\n<3",
            'all_host_groups' => true,
            'host_ids' => [$hostId],
            'excluded_host_ids' => [$hostId],
            'poller_ids' => [$pollerId],
            'all_image_folders' => false,
            'image_folder_ids' => [$folderId],
        ]])->toArray();

        self::assertResponseStatusCodeSame(201);
        $id = $body['id'];
        Assert::integer($id);
        $host = ['id' => $hostId, 'name' => "host-{$this->tag}"];
        $expected = [
            'id' => $id,
            'name' => "Équipe {$this->tag}",
            'description' => 'Nuit',
            'activated' => true,
            'access_groups' => [['id' => $groupId, 'name' => "ops-{$this->tag}"]],
            'comment' => "Astreinte\n<3",
            'all_hosts' => false,
            'hosts' => [$host],
            'all_host_groups' => true,
            'host_groups' => [],
            'excluded_hosts' => [$host],
            'all_service_groups' => false,
            'service_groups' => [],
            'meta_services' => [],
            'all_image_folders' => false,
            'image_folders' => [['id' => $folderId, 'name' => "folder-{$this->tag}"]],
            'pollers' => [['id' => $pollerId, 'name' => "p-{$this->tag}"]],
            'host_categories' => [],
            'service_categories' => [],
        ];
        self::assertEquals($expected, $body);
        self::assertEquals($expected, $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray());
        self::assertSame(1, $this->countRows('acl_resources', ['acl_res_id' => $id, 'all_hostgroups' => '1', 'all_hosts' => '0', 'changed' => 1]));
        self::assertSame(1, $this->countRows('acl_groups', ['acl_group_id' => $groupId, 'acl_group_changed' => 1]));
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'resource access', 'object_id' => $id, 'action_type' => 'a']));
    }

    public function testItReadsANameStoredByLegacyAndRefusesToTakeItAgain(): void
    {
        $id = $this->insert('acl_resources', ['acl_res_name' => "&Eacute;quipe {$this->tag}", 'acl_res_activate' => '1']);
        $this->login();

        self::assertSame("Équipe {$this->tag}", $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray()['name']);

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "Équipe {$this->tag}"]]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testANameIsTakenWhateverItsCase(): void
    {
        $this->insertResourceAccess('ops');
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

    public function testItDeletesAResourceAccessWithItsLinks(): void
    {
        $id = $this->insertResourceAccess('ops');
        $this->target('acl_resources_host_relations', 'host_host_id', $id, $this->insertHost('host'));
        $this->link('acl_res_group_relations', 'acl_res_id', $id, $this->insertGroup('ops'));
        $this->login();

        $this->request('DELETE', self::URI . "/{$id}", ['headers' => self::JSON]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->countRows('acl_resources', ['acl_res_id' => $id]));
        self::assertSame([], $this->storedTargets('acl_resources_host_relations', 'host_host_id', $id));
        self::assertSame(0, $this->countRows('acl_res_group_relations', ['acl_res_id' => $id]));

        foreach (['GET', 'DELETE'] as $method) {
            $this->request($method, self::URI . "/{$id}", ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testItDuplicatesAResourceAccess(): void
    {
        $id = $this->insertResourceAccess('ops', ['acl_res_alias' => 'Operators', 'acl_res_activate' => '0', 'all_hosts' => '1']);
        $cloudRule = $this->insertGroup('rule', ['cloud_specific' => 1]);
        $this->link('acl_res_group_relations', 'acl_res_id', $id, $cloudRule);
        $folder = $this->insertFolder('folder');
        $this->target('acl_resources_image_folder_relations', 'dir_id', $id, $folder);
        $this->login();

        $outcomes = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id, 999999], 'nb_duplicates' => 2]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame([204, 204, 404], array_column($outcomes, 'status'));
        $copyId = $this->connection->fetchOne('SELECT acl_res_id FROM acl_resources WHERE acl_res_name = ?', ["ops-{$this->tag}_2"]);
        Assert::integerish($copyId);
        $copyId = (int) $copyId;
        self::assertSame(1, $this->countRows('acl_resources', ['acl_res_id' => $copyId, 'acl_res_alias' => 'Operators', 'acl_res_activate' => '0', 'all_hosts' => '1']));
        self::assertSame([$folder], $this->storedTargets('acl_resources_image_folder_relations', 'dir_id', $copyId));
        self::assertSame(1, $this->countRows('acl_res_group_relations', ['acl_res_id' => $copyId, 'acl_group_id' => $cloudRule]));
    }

    /**
     * @return iterable<string, array{string, string, array<string, int|string>}>
     */
    public static function provideTargets(): iterable
    {
        yield 'hosts' => ['hosts', 'host', ['host_name' => '%s', 'host_register' => '1']];

        yield 'host groups' => ['host_groups', 'hostgroup', ['hg_name' => '%s']];

        yield 'service groups' => ['service_groups', 'servicegroup', ['sg_name' => '%s', 'sg_alias' => 'x']];

        yield 'meta services' => ['meta_services', 'meta_service', ['meta_name' => '%s']];

        yield 'image folders' => ['image_folders', 'view_img_dir', ['dir_name' => '%s']];

        yield 'pollers' => ['pollers', 'nagios_server', ['name' => '%s', 'uid' => 1]];

        yield 'host categories' => ['host_categories', 'hostcategories', ['hc_name' => '%s', 'hc_alias' => 'x']];

        yield 'service categories' => ['service_categories', 'service_categories', ['sc_name' => '%s', 'sc_description' => 'x']];
    }

    /**
     * @param array<string, int|string> $columns
     */
    #[DataProvider('provideTargets')]
    public function testItListsTheTargetsToChooseFromAndLinksOne(string $path, string $table, array $columns): void
    {
        $name = "t-{$this->tag}";
        $targetId = $this->insert($table, array_map(static fn (int|string $value): int|string => $value === '%s' ? $name : $value, $columns));
        $id = $this->insertResourceAccess('ops', ['all_image_folders' => 0]);
        $this->login();

        $body = $this->request('GET', self::URI . "/{$path}", ['headers' => self::JSON, 'query' => ['name' => ['lk' => $this->tag]]])->toArray();
        self::assertSame([['id' => $targetId, 'name' => $name]], $body);

        $key = ($path === 'host_categories' || $path === 'service_categories' ? mb_substr($path, 0, -3) . 'y' : mb_substr($path, 0, -1)) . '_ids';
        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [$key => [$targetId]]])->toArray();
        self::assertSame([['id' => $targetId, 'name' => $name]], $body[$path]);
    }

    public function testAHostTemplateIsNotAHost(): void
    {
        $this->insertHost('template', '0');
        $this->login();

        self::assertSame([], $this->request('GET', self::URI . '/hosts', ['headers' => self::JSON, 'query' => ['name' => ['lk' => $this->tag]]])->toArray());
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

        yield 'unknown host' => [['host_ids' => [999999]]];

        yield 'unknown excluded host' => [['excluded_host_ids' => [999999]]];

        yield 'unknown category' => [['service_category_ids' => [999999]]];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $id = $this->insertResourceAccess('ops');
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "new-{$this->tag}", ...$input]]);
        self::assertResponseStatusCodeSame(422);

        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => $input]);
        self::assertResponseStatusCodeSame(422);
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
        $id = $this->insertResourceAccess('ops');
        $this->loginAsPageUser($accessRight);

        foreach (['', "/{$id}"] as $path) {
            $this->request('GET', self::URI . $path, ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame($readStatus);
        }
        foreach ([
            ['GET', '/access_groups', self::JSON, null, 200],
            ['GET', '/hosts', self::JSON, null, 200],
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
    private function insertResourceAccess(string $name, array $columns = []): int
    {
        return $this->insert('acl_resources', ['acl_res_name' => "{$name}-{$this->tag}", 'acl_res_activate' => '1', ...$columns]);
    }

    private function insertHost(string $name, string $register = '1'): int
    {
        return $this->insert('host', ['host_name' => "{$name}-{$this->tag}", 'host_register' => $register]);
    }

    private function insertFolder(string $name): int
    {
        return $this->insert('view_img_dir', ['dir_name' => "{$name}-{$this->tag}"]);
    }

    private function target(string $table, string $column, int $id, int ...$targetIds): void
    {
        foreach ($targetIds as $targetId) {
            $this->connection->insert($table, ['acl_res_id' => $id, $column => $targetId]);
        }
    }

    /**
     * @return list<int> sorted
     */
    private function storedTargets(string $table, string $column, int $id): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->connection->fetchFirstColumn("SELECT {$column} FROM {$table} WHERE acl_res_id = ? ORDER BY {$column}", [$id]);

        return array_map(intval(...), $ids);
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
