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

namespace Tests\Core\Common\Infrastructure\RequestParameters\Normalizer;

use Centreon\Infrastructure\RequestParameters\RequestParametersTranslatorException;
use Core\Common\Infrastructure\RequestParameters\Normalizer\DateToTimestampNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DateToTimestampNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{int|string|null, int|null}>
     */
    public static function provideValidValues(): iterable
    {
        yield 'ISO 8601 date with offset' => ['2026-06-06T00:00:00+00:00', 1780704000];

        yield 'integer timestamp' => [1780704000, 1780704000];

        yield 'numeric string timestamp' => ['1780704000', 1780704000];

        yield 'null' => [null, null];
    }

    #[DataProvider('provideValidValues')]
    public function testValidValueIsNormalizedToTimestamp(int|string|null $value, ?int $expectedTimestamp): void
    {
        self::assertSame($expectedTimestamp, (new DateToTimestampNormalizer())->normalize($value));
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideInvalidValues(): iterable
    {
        yield 'invalid date' => ['not-a-date', 'Invalid date "not-a-date"'];

        yield 'empty string' => ['', 'Invalid date ""'];

        yield 'blank string' => ['  ', 'Invalid date "  "'];

        yield 'nonexistent date' => ['2026-02-30T00:00:00+00:00', 'Invalid date "2026-02-30T00:00:00+00:00"'];

        yield 'nonexistent date without time' => ['2026-04-31', 'Invalid date "2026-04-31"'];

        yield 'array' => [[1], 'Invalid date: array given'];

        yield 'boolean' => [true, 'Invalid date: bool given'];

        yield 'float' => [1780704000.5, 'Invalid date: float given'];
    }

    #[DataProvider('provideInvalidValues')]
    public function testInvalidValueIsRejected(mixed $value, string $expectedMessage): void
    {
        try {
            (new DateToTimestampNormalizer())->normalize($value);
            self::fail('A RequestParametersTranslatorException was expected.');
        } catch (RequestParametersTranslatorException $exception) {
            self::assertSame($expectedMessage, $exception->getMessage());
            self::assertSame(400, $exception->getCode());
        }
    }
}
