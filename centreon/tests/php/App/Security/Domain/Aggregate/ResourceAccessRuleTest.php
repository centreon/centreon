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

namespace Tests\App\Security\Domain\Aggregate;

use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ResourceAccessRule;
use PHPUnit\Framework\TestCase;

final class ResourceAccessRuleTest extends TestCase
{
    public function testItKeepsItsIdAndName(): void
    {
        $rule = new ResourceAccessRule(new AccessGroupId(3), 'Web team');

        self::assertSame([3, 'Web team'], [$rule->id->value, $rule->name]);
    }

    public function testAnEmptyNameIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ResourceAccessRule(new AccessGroupId(3), '');
    }
}
