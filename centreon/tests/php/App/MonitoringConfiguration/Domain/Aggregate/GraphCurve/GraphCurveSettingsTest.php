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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\GraphCurve;

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveLineColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveOrder;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\HexColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\LegendValues;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\Transparency;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GraphCurveSettingsTest extends TestCase
{
    public function testAColourIsWrittenInEitherCase(): void
    {
        self::assertSame('#1e90FF', (new HexColor('#1e90FF'))->value);
        self::assertTrue((new HexColor('#1e90ff'))->equals(new HexColor('#1E90FF')));
        self::assertFalse((new HexColor('#1e90ff'))->equals(new HexColor('#1E90FE')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidColors(): iterable
    {
        yield 'empty' => [''];

        yield 'without hash' => ['1E90FF'];

        yield 'short form' => ['#FFF'];

        yield 'with alpha' => ['#1E90FFAA'];

        yield 'not hexadecimal' => ['#1E90FG'];

        yield 'named' => ['blue'];

        yield 'trailing line break' => ["#1E90FF\n"];
    }

    #[DataProvider('invalidColors')]
    public function testItRejectsAnInvalidColor(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new HexColor($value);
    }

    public function testAManualLineNeedsAColor(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CurveLineColor(CurveColorModeEnum::Manual, null);
    }

    public function testARandomLineMayKeepAColor(): void
    {
        $kept = CurveLineColor::random(new HexColor('#000000'));
        self::assertFalse($kept->isManual());
        self::assertSame('#000000', $kept->color?->value);

        self::assertNull(CurveLineColor::random()->color);
        self::assertTrue(CurveLineColor::manual(new HexColor('#FF0000'))->isManual());
    }

    public function testTheTransparencyIsAPercentage(): void
    {
        self::assertSame(1, (new Transparency(1))->value);
        self::assertSame(100, (new Transparency(100))->value);
        self::assertSame(80, Transparency::default()->value);
        self::assertEqualsWithDelta(0.2, Transparency::default()->opacity(), 0.0001);
        self::assertEqualsWithDelta(0.99, (new Transparency(1))->opacity(), 0.0001);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidTransparencies(): iterable
    {
        yield 'negative' => [-1];

        yield 'zero, which the graphs read as no setting' => [0];

        yield 'above 100' => [101];
    }

    #[DataProvider('invalidTransparencies')]
    public function testItRejectsAnInvalidTransparency(int $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Transparency($value);
    }

    public function testTheOrderRangesFrom1To100(): void
    {
        self::assertSame(1, (new CurveOrder(1))->value);
        self::assertSame(100, (new CurveOrder(100))->value);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidOrders(): iterable
    {
        yield 'zero' => [0];

        yield 'above 100' => [101];
    }

    #[DataProvider('invalidOrders')]
    public function testItRejectsAnInvalidOrder(int $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CurveOrder($value);
    }

    public function testTheLegendPrintsTheAverageOnlyByDefault(): void
    {
        self::assertEquals(new LegendValues(minimum: false, maximum: false, average: true), LegendValues::default());
    }
}
