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

namespace Tests\App\AiConfiguration\Domain\Model\AiProvider;

use App\AiConfiguration\Domain\Llm\LlmUsage;
use App\AiConfiguration\Domain\Model\AiProvider\TierPricing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TierPricingTest extends TestCase
{
    public function testTheCostCountsInputAndOutputTokens(): void
    {
        self::assertEqualsWithDelta(10.5, new TierPricing(3.0, 15.0)->costOf(new LlmUsage(1_000_000, 500_000)), 0.0001);
    }

    public function testASelfHostedModelMayBeFree(): void
    {
        self::assertSame(0.0, new TierPricing(0.0, 0.0)->costOf(new LlmUsage(1_000, 1_000)));
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function provideNegativePrices(): iterable
    {
        yield 'input' => [-0.1, 1.0];

        yield 'output' => [1.0, -0.1];
    }

    #[DataProvider('provideNegativePrices')]
    public function testANegativePriceIsRejected(float $input, float $output): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new TierPricing($input, $output);
    }
}
