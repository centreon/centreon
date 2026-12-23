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

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup\AccessGroupApiTestCase;

final class AccessRulesReloadApiTest extends AccessGroupApiTestCase
{
    protected const URI = '/api/administration/access_rules_reload';

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_ACL_RELOAD_ACL_R[W] (www/install/insertTopology.sql)
    protected const TOPOLOGY_PAGES = [5, 502, 50205];

    public function testItListsEachConnectedUserOnceWithoutTheAdministrators(): void
    {
        $operator = $this->insertContact('operator');
        $this->insertSession($operator, 1_700_000_000);
        $this->insertSession($operator, 1_700_000_600, '1');
        $silent = $this->insertContact('silent');
        $this->insertSession($silent, null);
        $this->insertSession($this->insertContact('root', admin: true), 1_700_000_000);
        $this->insertContact('absent');

        $this->login();
        $response = $this->request('GET', self::URI . '/users', ['headers' => self::JSON]);

        self::assertResponseStatusCodeSame(200);
        $users = array_values(array_filter(
            $response->toArray(),
            fn (mixed $user): bool => is_array($user) && is_string($user['name']) && str_ends_with($user['name'], $this->tag),
        ));
        self::assertSame([
            [
                'id' => $operator,
                'name' => "operator-{$this->tag}",
                'sessions_count' => 2,
                'last_activity' => '2023-11-14T22:23:20+00:00',
                'is_reload_pending' => true,
            ],
            [
                'id' => $silent,
                'name' => "silent-{$this->tag}",
                'sessions_count' => 1,
                'last_activity' => null,
                'is_reload_pending' => false,
            ],
        ], $users);
    }

    public function testItReloadsTheRulesForTheChosenUsers(): void
    {
        [$chosen, $other, $resourceId] = $this->insertReloadable();

        $this->login();
        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['user_ids' => [$chosen]]]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(1, $this->countRows('session', ['user_id' => $chosen, 'update_acl' => '1']));
        self::assertSame(1, $this->countRows('session', ['user_id' => $other, 'update_acl' => '0']));
        self::assertSame(1, $this->countRows('acl_resources', ['acl_res_id' => $resourceId, 'changed' => 1]));
    }

    public function testItReloadsTheRulesForEveryone(): void
    {
        [$first, $second, $resourceId] = $this->insertReloadable();

        $this->login();
        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => new \ArrayObject()]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(1, $this->countRows('session', ['user_id' => $first, 'update_acl' => '1']));
        self::assertSame(1, $this->countRows('session', ['user_id' => $second, 'update_acl' => '1']));
        self::assertSame(1, $this->countRows('acl_resources', ['acl_res_id' => $resourceId, 'changed' => 1]));
    }

    /**
     * @param array<mixed> $userIds
     */
    #[DataProvider('invalidUserIds')]
    public function testItRefusesInvalidUsers(array $userIds): void
    {
        [$user] = $this->insertReloadable();

        $this->login();
        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['user_ids' => $userIds]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->countRows('session', ['user_id' => $user, 'update_acl' => '0']));
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function invalidUserIds(): iterable
    {
        // an emptied selection must not reload everyone
        yield 'none' => [[]];

        yield 'zero' => [[0]];

        yield 'text' => [['all']];
    }

    #[DataProvider('accessRights')]
    public function testItFollowsTheMenuAccess(?int $accessRight, int $listStatus, int $reloadStatus): void
    {
        $this->loginAsPageUser($accessRight);

        $this->request('GET', self::URI . '/users', ['headers' => self::JSON]);
        self::assertResponseStatusCodeSame($listStatus);

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => new \ArrayObject()]);
        self::assertResponseStatusCodeSame($reloadStatus);
    }

    /**
     * @return iterable<string, array{?int, int, int}>
     */
    public static function accessRights(): iterable
    {
        yield 'no access' => [null, 403, 403];

        yield 'read only' => [self::ACL_ACCESS_READ_ONLY, 200, 403];

        yield 'read and write' => [self::ACL_ACCESS_READ_WRITE, 200, 204];
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI . '/users', ['headers' => self::JSON]);
        self::assertResponseStatusCodeSame(401);

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => new \ArrayObject()]);
        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return array{int, int, int} two connected users and a resource access up to date
     */
    private function insertReloadable(): array
    {
        $users = [];
        foreach (['first', 'second'] as $name) {
            $users[] = $userId = $this->insertContact($name);
            $this->insertSession($userId, 1_700_000_000);
        }

        return [$users[0], $users[1], $this->insert('acl_resources', ['acl_res_name' => "resource-{$this->tag}", 'changed' => 0])];
    }

    private function insertSession(int $userId, ?int $lastReload, string $updateAcl = '0'): void
    {
        $this->connection->insert('session', [
            'session_id' => bin2hex(random_bytes(16)),
            'user_id' => $userId,
            'last_reload' => $lastReload,
            'update_acl' => $updateAcl,
        ]);
    }
}
