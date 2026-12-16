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

namespace Tests\Core\Security\AccessGroup\Infrastructure\Repository;

use Core\Security\AccessGroup\Infrastructure\Repository\DbAccessGroupFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DbAccessGroupFactoryTest extends TestCase
{
    #[DataProvider('changedFlagProvider')]
    public function testChangedReflectsTheFlag(int $flag, bool $expectedChanged): void
    {
        $accessGroup = DbAccessGroupFactory::createFromRecord([
            'acl_group_id' => '1',
            'acl_group_name' => 'name',
            'acl_group_alias' => 'alias',
            'acl_group_activate' => '1',
            'acl_group_changed' => $flag,
            'claim_value' => '',
            'priority' => 0,
        ]);

        $this->assertSame($expectedChanged, $accessGroup->hasChanged());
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
}
