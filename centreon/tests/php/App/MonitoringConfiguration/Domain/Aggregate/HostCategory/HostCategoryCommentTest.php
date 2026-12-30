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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\HostCategory;

use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HostCategoryCommentTest extends TestCase
{
    // Literal bound: the size of the `hostcategories.hc_comment` TEXT column, in bytes.
    public function testItAcceptsTheMaximumSizeInBytes(): void
    {
        $value = str_repeat('a', 65535);

        self::assertSame($value, (new HostCategoryComment($value))->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejected(): iterable
    {
        yield 'empty' => [''];

        yield 'one byte over the maximum' => [str_repeat('a', 65536)];

        // 21846 three-byte characters: under the limit in characters, over it in bytes
        yield 'over the maximum in bytes only' => [str_repeat('€', 21846)];
    }

    #[DataProvider('provideRejected')]
    public function testItRejects(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new HostCategoryComment($value);
    }

    public function testItKeepsTheValueUntrimmed(): void
    {
        self::assertSame(" a comment\n", (new HostCategoryComment(" a comment\n"))->value);
    }
}
