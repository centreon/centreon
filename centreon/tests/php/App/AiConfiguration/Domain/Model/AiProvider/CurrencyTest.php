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

use App\AiConfiguration\Domain\Model\AiProvider\Currency;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CurrencyTest extends TestCase
{
    public function testACurrencyIsNormalized(): void
    {
        self::assertSame('EUR', new Currency(' eur ')->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidCodes(): iterable
    {
        yield 'empty' => [''];

        yield 'too short' => ['EU'];

        yield 'too long' => ['EURO'];

        yield 'not letters' => ['E1R'];
    }

    #[DataProvider('provideInvalidCodes')]
    public function testACurrencyIsAThreeLetterCode(string $code): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Currency($code);
    }
}
