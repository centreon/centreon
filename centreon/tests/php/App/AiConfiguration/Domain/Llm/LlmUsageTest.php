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

namespace Tests\App\AiConfiguration\Domain\Llm;

use App\AiConfiguration\Domain\Llm\LlmUsage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LlmUsageTest extends TestCase
{
    public function testAProviderMayReportNoUsage(): void
    {
        $usage = new LlmUsage(0, 0);

        self::assertSame(0, $usage->inputTokens);
        self::assertSame(0, $usage->outputTokens);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function provideNegativeCounts(): iterable
    {
        yield 'input' => [-1, 0];

        yield 'output' => [0, -1];
    }

    #[DataProvider('provideNegativeCounts')]
    public function testANegativeCountIsRejected(int $inputTokens, int $outputTokens): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LlmUsage($inputTokens, $outputTokens);
    }
}
