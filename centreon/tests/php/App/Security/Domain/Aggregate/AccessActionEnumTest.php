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

use App\Security\Domain\Aggregate\AccessActionCategoryEnum;
use App\Security\Domain\Aggregate\AccessActionEnum;
use PHPUnit\Framework\TestCase;

final class AccessActionEnumTest extends TestCase
{
    public function testEachActionIsInTheCategoryItsNameTells(): void
    {
        foreach (AccessActionEnum::cases() as $action) {
            $name = $action->value;
            $expected = match (true) {
                str_starts_with($name, 'service_') => AccessActionCategoryEnum::Service,
                str_starts_with($name, 'host_') => AccessActionCategoryEnum::Host,
                str_starts_with($name, 'global_') => AccessActionCategoryEnum::Engine,
                str_ends_with($name, '_commands') => AccessActionCategoryEnum::Command,
                str_ends_with($name, '_cfg'), $name === 'generate_trap' => AccessActionCategoryEnum::Poller,
                $name === 'manage_tokens' => AccessActionCategoryEnum::Administration,
                default => AccessActionCategoryEnum::Global,
            };

            self::assertSame($expected, $action->category(), $name);
        }
    }
}
