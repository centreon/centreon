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

namespace Tests\App\ActivityLogging\Domain\Aggregate;

use App\ActivityLogging\Domain\Aggregate\TargetName;
use PHPUnit\Framework\TestCase;

final class TargetNameTest extends TestCase
{
    public function testItAcceptsAnEmptyNameStoredByALegacyWriter(): void
    {
        self::assertSame('', (new TargetName(''))->value);
    }

    public function testItAcceptsANameAsLongAsTheColumn(): void
    {
        self::assertSame(255, mb_strlen((new TargetName(str_repeat('a', 255)))->value));
    }

    public function testItRejectsANameLongerThanTheColumn(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new TargetName(str_repeat('a', 256));
    }
}
