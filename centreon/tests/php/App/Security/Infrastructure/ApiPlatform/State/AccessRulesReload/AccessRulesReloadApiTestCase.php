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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\AccessRulesReload;

use Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup\AccessGroupApiTestCase;

abstract class AccessRulesReloadApiTestCase extends AccessGroupApiTestCase
{
    protected const URI = '/api/administration/access_rules_reload';

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_ACL_RELOAD_ACL_R[W] (www/install/insertTopology.sql)
    protected const TOPOLOGY_PAGES = [5, 502, 50205];

    /**
     * @return array{int, int, int} two connected users and a resource access up to date
     */
    final protected function insertReloadable(): array
    {
        $users = [];
        foreach (['first', 'second'] as $name) {
            $users[] = $userId = $this->insertContact($name);
            $this->insertSession($userId, 1_700_000_000);
        }

        return [$users[0], $users[1], $this->insert('acl_resources', ['acl_res_name' => "resource-{$this->tag}", 'changed' => 0])];
    }

    final protected function insertSession(int $userId, ?int $lastReload, string $updateAcl = '0'): void
    {
        $this->connection->insert('session', [
            'session_id' => bin2hex(random_bytes(16)),
            'user_id' => $userId,
            'last_reload' => $lastReload,
            'update_acl' => $updateAcl,
        ]);
    }
}
