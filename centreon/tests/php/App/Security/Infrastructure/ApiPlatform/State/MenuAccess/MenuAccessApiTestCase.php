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

use Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup\AccessGroupApiTestCase;
use Webmozart\Assert\Assert;

abstract class MenuAccessApiTestCase extends AccessGroupApiTestCase
{
    protected const URI = '/api/administration/menu_accesses';

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_ACL_MENUS_ACCESS_R[W] (www/install/insertTopology.sql)
    protected const TOPOLOGY_PAGES = [5, 502, 50201];

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    final public static function provideInvalidInputs(): iterable
    {
        yield 'blank name' => [['name' => '  ']];

        yield 'HTML entity in the name' => [['name' => '&lt;ops&gt;']];

        yield 'nested HTML entity in the name' => [['name' => 'R&amp;lt;D']];

        yield 'forbidden characters in the name' => [['name' => '<b>ops</b>']];

        yield 'name too long' => [['name' => str_repeat('a', 256)]];

        yield 'alias too long' => [['alias' => str_repeat('a', 256)]];

        yield 'too many pages' => [['pages' => array_map(static fn (int $id): array => ['id' => $id, 'right' => 'read_write'], range(1, 10001))]];

        yield 'forbidden characters in the alias' => [['alias' => '<b>ops</b>']];

        yield 'comment too long' => [['comment' => str_repeat('é', 32768)]];

        yield 'null id' => [['access_group_ids' => [null]]];

        yield 'unknown access group' => [['access_group_ids' => [999999]]];

        yield 'unknown page' => [['pages' => [['id' => 999999, 'right' => 'read_only']]]];

        yield 'page id that is not positive' => [['pages' => [['id' => 0, 'right' => 'read_only']]]];

        yield 'two rights on a page' => [['pages' => [['id' => 1, 'right' => 'read_only'], ['id' => 1, 'right' => 'read_write']]]];
    }

    /**
     * @param array<string, int|string> $columns
     */
    final protected function insertMenuAccess(string $name, array $columns = []): int
    {
        return $this->insert('acl_topology', ['acl_topo_name' => "{$name}-{$this->tag}", 'acl_topo_activate' => '1', ...$columns]);
    }

    final protected function give(int $id, int $pageId, int $right): void
    {
        $this->connection->insert('acl_topology_relations', ['acl_topo_id' => $id, 'topology_topology_id' => $pageId, 'access_right' => $right]);
    }

    final protected function pageId(int $page): int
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
    final protected function listNames(array $query): array
    {
        /** @var list<array{name: string}> $members */
        $members = $this->request('GET', self::URI, ['headers' => self::JSON, 'query' => $query])->toArray();

        return array_column($members, 'name');
    }
}
