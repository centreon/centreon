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
use Webmozart\Assert\Assert;

final class CreateResourceAccessProcessorTest extends ResourceAccessApiTestCase
{
    public function testItCreatesAResourceAccess(): void
    {
        $groupId = $this->insertGroup('ops');
        $hostId = $this->insertHost('host');
        $excludedHostId = $this->insertHost('excluded');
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
            'excluded_host_ids' => [$excludedHostId],
            'poller_ids' => [$pollerId],
            'all_image_folders' => false,
            'image_folder_ids' => [$folderId],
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
            'comment' => "Astreinte\n<3",
            'all_hosts' => false,
            'hosts' => [['id' => $hostId, 'name' => "host-{$this->tag}"]],
            'all_host_groups' => true,
            'host_groups' => [],
            'excluded_hosts' => [['id' => $excludedHostId, 'name' => "excluded-{$this->tag}"]],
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
        self::assertSame([$hostId], $this->storedTargets('acl_resources_host_relations', 'host_host_id', $id));
        self::assertSame([$excludedHostId], $this->storedTargets('acl_resources_hostex_relations', 'host_host_id', $id));
        self::assertSame(1, $this->countRows('acl_groups', ['acl_group_id' => $groupId, 'acl_group_changed' => 1]));
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'resource access', 'object_id' => $id, 'action_type' => 'a']));
    }

    public function testItReadsANameStoredByLegacyAndRefusesToTakeItAgain(): void
    {
        $id = $this->insert('acl_resources', ['acl_res_name' => "&Eacute;quipe {$this->tag}", 'acl_res_activate' => '1']);
        $this->login();

        self::assertSame("Équipe {$this->tag}", $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray()['name']);
        self::assertSame(["Équipe {$this->tag}"], $this->listNames(['search' => "Équipe {$this->tag}"]));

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

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "new-{$this->tag}", ...$input]]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testItIncludesAllTheImageFoldersByDefaultAsLegacyDoes(): void
    {
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}"]])->toArray();

        self::assertSame([true, false, false, false], [$body['all_image_folders'], $body['all_hosts'], $body['all_host_groups'], $body['all_service_groups']]);
        self::assertSame(1, $this->countRows('acl_resources', ['acl_res_name' => "ops-{$this->tag}", 'all_image_folders' => 1]));
    }

    public function testItCanBeCreatedDisabled(): void
    {
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'activated' => false]])->toArray();

        self::assertFalse($body['activated']);
        self::assertSame(1, $this->countRows('acl_resources', ['acl_res_activate' => '0', 'acl_res_name' => "ops-{$this->tag}"]));
    }

    public function testTheIdsOfATypeIncludedAsAWholeAreIgnored(): void
    {
        $this->login();

        foreach (['host', 'host_group', 'service_group', 'image_folder'] as $type) {
            $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "{$type}-{$this->tag}", "all_{$type}s" => true, "{$type}_ids" => [999999]]])->toArray();
            self::assertSame([true, []], [$body["all_{$type}s"], $body["{$type}s"]]);
        }
    }

    public function testTheImageFoldersOfTheSystemAreLinkedFromTheCreation(): void
    {
        $this->connection->executeStatement("DELETE FROM view_img_dir WHERE dir_name = 'ppm'");
        $systemFolder = $this->insert('view_img_dir', ['dir_name' => 'ppm', 'dir_alias' => 'ppm']);
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'all_image_folders' => false]])->toArray();

        self::assertSame([], $body['image_folders']);
        Assert::integer($body['id']);
        self::assertContains($systemFolder, $this->storedTargets('acl_resources_image_folder_relations', 'dir_id', $body['id']));
    }
}
