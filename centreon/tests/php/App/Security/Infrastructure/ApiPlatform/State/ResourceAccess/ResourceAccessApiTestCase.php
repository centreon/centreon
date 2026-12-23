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

use Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup\AccessGroupApiTestCase;

abstract class ResourceAccessApiTestCase extends AccessGroupApiTestCase
{
    protected const URI = '/api/administration/resource_accesses';

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_ACL_RESOURCES_ACCESS_R[W] (www/install/insertTopology.sql)
    protected const TOPOLOGY_PAGES = [5, 502, 50202];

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

        yield 'forbidden characters in the description' => [['description' => '<b>ops</b>']];

        yield 'description too long' => [['description' => str_repeat('a', 256)]];

        yield 'comment too long, in bytes' => [['comment' => str_repeat('é', 32768)]];

        yield 'null id' => [['access_group_ids' => [null]]];

        yield 'unknown access group' => [['access_group_ids' => [999999]]];

        yield 'unknown host' => [['host_ids' => [999999]]];

        yield 'unknown excluded host' => [['excluded_host_ids' => [999999]]];

        yield 'unknown category' => [['service_category_ids' => [999999]]];
    }

    /**
     * @param array<string, int|string> $columns
     */
    final protected function insertResourceAccess(string $name, array $columns = []): int
    {
        return $this->insert('acl_resources', ['acl_res_name' => "{$name}-{$this->tag}", 'acl_res_activate' => '1', ...$columns]);
    }

    final protected function insertHost(string $name, string $register = '1'): int
    {
        return $this->insert('host', ['host_name' => "{$name}-{$this->tag}", 'host_register' => $register]);
    }

    final protected function insertFolder(string $name): int
    {
        return $this->insert('view_img_dir', ['dir_name' => "{$name}-{$this->tag}"]);
    }

    final protected function target(string $table, string $column, int $id, int ...$targetIds): void
    {
        foreach ($targetIds as $targetId) {
            $this->connection->insert($table, ['acl_res_id' => $id, $column => $targetId]);
        }
    }

    /**
     * @return list<int> sorted
     */
    final protected function storedTargets(string $table, string $column, int $id): array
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
    final protected function listNames(array $query): array
    {
        /** @var list<array{name: string}> $members */
        $members = $this->request('GET', self::URI, ['headers' => self::JSON, 'query' => $query])->toArray();

        return array_column($members, 'name');
    }
}
