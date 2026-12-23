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

final class MenuAccessSelectorsTest extends MenuAccessApiTestCase
{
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

    public function testTheSiblingsAreInTheOrderOfTheMenu(): void
    {
        $this->insert('topology', ['topology_name' => 'last', 'topology_parent' => 502, 'topology_page' => 50299, 'topology_group' => 9, 'topology_order' => 90]);
        $this->insert('topology', ['topology_name' => 'first', 'topology_parent' => 502, 'topology_page' => 50298, 'topology_group' => 9, 'topology_order' => 90]);
        $this->login();

        $names = array_column($this->request('GET', self::URI . '/pages', ['headers' => self::JSON])->toArray(), 'name');

        self::assertSame(['first', 'last'], array_values(array_intersect($names, ['first', 'last'])));
    }
}
