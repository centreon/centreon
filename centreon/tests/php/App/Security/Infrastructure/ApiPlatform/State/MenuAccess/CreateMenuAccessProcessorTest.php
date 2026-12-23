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
use Webmozart\Assert\Assert;

final class CreateMenuAccessProcessorTest extends MenuAccessApiTestCase
{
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

    public function testItRefusesAnUnknownRight(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "new-{$this->tag}", 'pages' => [['id' => 1, 'right' => 'all']]]]);

        self::assertContains($response->getStatusCode(), [400, 422]);
        self::assertSame(0, $this->countRows('acl_topology', ['acl_topo_name' => "new-{$this->tag}"]));
    }

    public function testTheTitleOfASectionIsNotAPage(): void
    {
        $section = $this->insert('topology', ['topology_name' => 'Section', 'topology_parent' => 502, 'topology_group' => 77]);
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'pages' => [['id' => $section, 'right' => 'read_only']]]]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testItCanBeCreatedDisabled(): void
    {
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'activated' => false]])->toArray();

        self::assertFalse($body['activated']);
        self::assertSame(1, $this->countRows('acl_topology', ['acl_topo_activate' => '0', 'acl_topo_name' => "ops-{$this->tag}"]));
    }
}
