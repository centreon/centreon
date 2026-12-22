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

use App\ActivityLogging\Domain\Aggregate\FieldChange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FieldChangeTest extends TestCase
{
    #[DataProvider('provideValues')]
    public function testItKeepsTheFieldAndReadsAnEmptyValueAsAbsent(?string $before, ?string $after, ?string $expectedBefore, ?string $expectedAfter): void
    {
        $change = new FieldChange('host_name', $before, $after);

        self::assertSame('host_name', $change->field);
        self::assertSame($expectedBefore, $change->before);
        self::assertSame($expectedAfter, $change->after);
    }

    /**
     * @return iterable<string, array{?string, ?string, ?string, ?string}>
     */
    public static function provideValues(): iterable
    {
        yield 'both values' => ['srv1', 'srv2', 'srv1', 'srv2'];

        yield 'empty values' => ['', '', null, null];

        yield 'absent values' => [null, null, null, null];

        yield 'literal zero' => ['0', '0', '0', '0'];
    }

    public function testItRejectsAnEmptyFieldName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new FieldChange('', 'before', 'after');
    }
}
