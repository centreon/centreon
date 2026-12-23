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

final class ReloadAccessRulesProcessorTest extends AccessRulesReloadApiTestCase
{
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
        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['user_ids' => null]]);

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

        yield 'too many' => [range(1, 10001)];

        yield 'zero' => [[0]];

        yield 'text' => [['all']];
    }

    /**
     * @return iterable<string, array{array<string, list<int>>|\ArrayObject<int, never>, int}>
     */
    public static function withoutUserIds(): iterable
    {
        yield 'left out' => [new \ArrayObject(), 422];

        yield 'another name' => [['ids' => [1]], 400];

        yield 'another case' => [['User_ids' => [1]], 422];
    }

    /**
     * @param array<string, list<int>>|\ArrayObject<int, never> $input
     */
    #[DataProvider('withoutUserIds')]
    public function testAnAbsentOrMisspelledPropertyDoesNotReloadEveryone(array|\ArrayObject $input, int $status): void
    {
        [$user] = $this->insertReloadable();
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => $input]);

        self::assertResponseStatusCodeSame($status);
        self::assertSame(1, $this->countRows('session', ['user_id' => $user, 'update_acl' => '0']));
    }

    #[DataProvider('accessRights')]
    public function testItFollowsTheMenuAccess(?int $accessRight, int $reloadStatus): void
    {
        $this->loginAsPageUser($accessRight);

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['user_ids' => null]]);
        self::assertResponseStatusCodeSame($reloadStatus);
    }

    /**
     * @return iterable<string, array{?int, int}>
     */
    public static function accessRights(): iterable
    {
        yield 'no access' => [null, 403];

        yield 'read only' => [self::ACL_ACCESS_READ_ONLY, 403];

        yield 'read and write' => [self::ACL_ACCESS_READ_WRITE, 204];
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['user_ids' => null]]);

        self::assertResponseStatusCodeSame(401);
    }
}
