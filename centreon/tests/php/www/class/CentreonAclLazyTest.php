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

namespace Tests\www\class;

use CentreonAclLazy;
use CentreonDB;
use CentreonDBStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CentreonAclLazyTest extends TestCase
{
    private const USER_ID = 3;
    private const GROUP_ID = 10;

    #[DataProvider('changedFlagProvider')]
    public function testChangedReflectsTheFlagOfTheAccessGroup(int $flag, bool $expectedChanged): void
    {
        $accessGroup = $this->lazyAclReading($flag)->getAccessGroups()->get(self::GROUP_ID);

        self::assertSame($expectedChanged, $accessGroup->hasChanged());
    }

    /**
     * The ACL cron marks the groups it is computing with 2 until it resets them: they are still not recomputed.
     *
     * @return \Generator<string, array{int, bool}>
     */
    public static function changedFlagProvider(): \Generator
    {
        yield 'not changed' => [0, false];

        yield 'changed' => [1, true];

        yield 'being computed by the ACL cron' => [2, true];
    }

    /**
     * The loader of a user who belongs to one access group, with the given flag. Its constructor opens its own database
     * connection: the loader is built without it, and loads the groups through a configuration database double.
     */
    private function lazyAclReading(int $flag): CentreonAclLazy
    {
        $statement = $this->createMock(CentreonDBStatement::class);
        $statement->method('execute')->willReturn(true);
        $statement->method('fetch')->willReturnOnConsecutiveCalls(
            [
                'acl_group_id' => self::GROUP_ID,
                'acl_group_name' => 'group-10',
                'acl_group_alias' => 'group 10',
                'acl_group_activate' => '1',
                'acl_group_changed' => $flag,
                'claim_value' => '',
                'priority' => 0,
            ],
            false,
        );
        $database = $this->createMock(CentreonDB::class);
        $database->method('prepare')->willReturn($statement);

        $reflection = new \ReflectionClass(CentreonAclLazy::class);
        $acl = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('userId')->setValue($acl, self::USER_ID);
        $reflection->getProperty('database')->setValue($acl, $database);
        $reflection->getProperty('accessGroups')->setValue($acl, $reflection->getMethod('findAccessGroups')->invoke($acl));

        return $acl;
    }
}
