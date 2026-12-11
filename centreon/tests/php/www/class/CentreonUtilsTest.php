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

namespace Tests\www\class;

use CentreonUtils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CentreonUtilsTest extends TestCase
{
    #[DataProvider('validGeoCoordsProvider')]
    public function testNormalizeGeoCoordsGivesTheStoredForm(string $coords, string $expectedCoords): void
    {
        self::assertSame($expectedCoords, CentreonUtils::normalizeGeoCoords($coords));
        self::assertSame($expectedCoords, CentreonUtils::normalizeGeoCoords($expectedCoords));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validGeoCoordsProvider(): iterable
    {
        yield 'already stored form' => ['48.85,2.35', '48.85,2.35'];

        yield 'integers' => ['48,2', '48,2'];

        yield 'signed values' => ['-48.85,+2.35', '-48.85,+2.35'];

        yield 'space after the comma' => ['48.85, 2.35', '48.85,2.35'];

        yield 'spaces around the comma' => ['48.85 , 2.35', '48.85,2.35'];

        yield 'surrounding whitespace' => ["  48.85,2.35\t", '48.85,2.35'];

        yield 'more than 6 decimals' => ['48.123456789,2.123456789', '48.123456,2.123456'];

        yield 'latitude limit after truncation' => ['90.0000001,0', '90.000000,0'];

        yield 'longitude limits' => ['-90,-180', '-90,-180'];

        yield 'longitude limit with decimals' => ['0,180.0000009', '0,180.000000'];
    }

    #[DataProvider('invalidGeoCoordsProvider')]
    public function testNormalizeGeoCoordsRejectsInvalidCoordinates(string $coords): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CentreonUtils::normalizeGeoCoords($coords);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidGeoCoordsProvider(): iterable
    {
        yield 'a place name' => ['Paris'];

        yield 'wrong separator' => ['80;20'];

        yield 'latitude out of range' => ['91,2'];

        yield 'latitude out of range by its decimals' => ['90.1,2'];

        yield 'longitude out of range' => ['48,180.5'];

        yield 'three parts' => ['48,2,3'];

        yield 'missing longitude' => ['48,'];

        yield 'space inside a number' => ['48. 85,2.35'];

        yield 'exponent notation' => ['1e1,2'];

        yield 'exponent after the sixth decimal' => ['48.123456e2,2'];

        yield 'text after the sixth decimal' => ['48,2.123456oops'];
    }

    #[DataProvider('emptyGeoCoordsProvider')]
    public function testNormalizeGeoCoordsGivesNullForAnEmptyValue(?string $coords): void
    {
        self::assertNull(CentreonUtils::normalizeGeoCoords($coords));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function emptyGeoCoordsProvider(): iterable
    {
        yield 'null' => [null];

        yield 'empty string' => [''];

        yield 'whitespace only' => ["  \t"];
    }

    #[DataProvider('storedGeoCoordsProvider')]
    public function testNormalizeStoredGeoCoordsRewritesOrClearsAStoredValue(
        ?string $storedCoords,
        ?string $expectedCoords,
    ): void {
        self::assertSame($expectedCoords, CentreonUtils::normalizeStoredGeoCoords($storedCoords));
    }

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function storedGeoCoordsProvider(): iterable
    {
        yield 'already stored form' => ['48.85,2.35', '48.85,2.35'];

        yield 'loose value' => ['48.123456789 , 2.35', '48.123456,2.35'];

        yield 'a place name' => ['Paris', null];

        yield 'out of range' => ['91,2', null];

        yield 'blank' => ['  ', null];

        yield 'null' => [null, null];
    }
}
