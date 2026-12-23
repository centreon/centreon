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

use Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup\AccessGroupApiTestCase;

abstract class ActionAccessApiTestCase extends AccessGroupApiTestCase
{
    protected const URI = '/api/administration/action_accesses';

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_ACL_ACTIONS_ACCESS_R[W] (www/install/insertTopology.sql)
    protected const TOPOLOGY_PAGES = [5, 502, 50204];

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

        yield 'null id' => [['access_group_ids' => [null]]];

        yield 'unknown access group' => [['access_group_ids' => [999999]]];
    }

    /**
     * @param array<string, int|string> $columns
     */
    final protected function insertActionAccess(string $name, array $columns = []): int
    {
        return $this->insert('acl_actions', ['acl_action_name' => "{$name}-{$this->tag}", 'acl_action_activate' => '1', ...$columns]);
    }

    final protected function allow(int $id, string ...$actions): void
    {
        foreach ($actions as $action) {
            $this->connection->insert('acl_actions_rules', ['acl_action_rule_id' => $id, 'acl_action_name' => $action]);
        }
    }

    /**
     * @return list<mixed> by name
     */
    final protected function storedActions(int $id): array
    {
        return $this->connection->fetchFirstColumn('SELECT acl_action_name FROM acl_actions_rules WHERE acl_action_rule_id = ? ORDER BY acl_action_name', [$id]);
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
