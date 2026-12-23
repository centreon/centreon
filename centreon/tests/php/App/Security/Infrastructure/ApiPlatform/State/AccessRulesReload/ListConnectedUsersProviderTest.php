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
use Webmozart\Assert\Assert;

final class ListConnectedUsersProviderTest extends AccessRulesReloadApiTestCase
{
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

    public function testItListsThemAsACollectionOfJsonLd(): void
    {
        $id = $this->insertContact('silent');
        $this->insertSession($id, null);
        $this->login();

        $body = $this->request('GET', self::URI . '/users', ['headers' => ['accept' => 'application/ld+json']])->toArray();

        Assert::isArray($body['member']);
        self::assertSame(count($body['member']), $body['totalItems']);
        $users = array_column($body['member'], null, 'id');
        Assert::isArray($users[$id]);
        self::assertSame([1, null, false], [$users[$id]['sessions_count'], $users[$id]['last_activity'], $users[$id]['is_reload_pending']]);
    }

    #[DataProvider('accessRights')]
    public function testItFollowsTheMenuAccess(?int $accessRight, int $listStatus): void
    {
        $this->loginAsPageUser($accessRight);

        $this->request('GET', self::URI . '/users', ['headers' => self::JSON]);
        self::assertResponseStatusCodeSame($listStatus);
    }

    /**
     * @return iterable<string, array{?int, int}>
     */
    public static function accessRights(): iterable
    {
        yield 'no access' => [null, 403];

        yield 'read only' => [self::ACL_ACCESS_READ_ONLY, 200];

        yield 'read and write' => [self::ACL_ACCESS_READ_WRITE, 200];
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI . '/users', ['headers' => self::JSON]);

        self::assertResponseStatusCodeSame(401);
    }
}
