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

use App\AiConfiguration\Domain\Model\AiProvider\SpendLimit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SpendLimitTest extends TestCase
{
    public function testEitherLimitIsEnough(): void
    {
        self::assertFalse(new SpendLimit()->hasAnyLimit());
        self::assertTrue(new SpendLimit(daily: 0.5)->hasAnyLimit());
        self::assertTrue(new SpendLimit(monthly: 0.5)->hasAnyLimit());
    }

    /**
     * @return iterable<string, array{?float, ?float}>
     */
    public static function provideInvalidLimits(): iterable
    {
        yield 'zero daily' => [0.0, null];

        yield 'negative daily' => [-1.0, null];

        yield 'zero monthly' => [null, 0.0];

        yield 'negative monthly' => [null, -1.0];
    }

    #[DataProvider('provideInvalidLimits')]
    public function testALimitIsGreaterThanZero(?float $daily, ?float $monthly): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SpendLimit($daily, $monthly);
    }
}
