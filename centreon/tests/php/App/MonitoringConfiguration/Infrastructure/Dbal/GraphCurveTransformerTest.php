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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalGraphCurveRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\GraphCurveTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type RowTypeAlias from DbalGraphCurveRepository
 */
final class GraphCurveTransformerTest extends TestCase
{
    public function testItReadsEveryColumn(): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row([
            'host_id' => '10',
            'service_id' => 20,
            'ds_legend' => 'Round trip',
            'ds_color_line_mode' => '0',
            'ds_color_line' => '#FF0000',
            'ds_filled' => '1',
            'ds_color_area' => '#00ff00',
            'ds_transparency' => '30',
            'ds_invert' => '1',
            'ds_stack' => '1',
            'ds_order' => 4,
            'ds_min' => '1',
            'ds_max' => '1',
            'ds_average' => '0',
            'ds_minmax_int' => '1',
            'comment' => 'note',
        ]));

        self::assertSame(12, $curve->id()->value);
        self::assertSame('rta', $curve->name->value);
        self::assertSame('rta*', $curve->metricName->value);
        self::assertSame(10, $curve->service?->hostId->value);
        self::assertSame(20, $curve->service->serviceId->value);
        self::assertSame('Round trip', $curve->legend?->value);
        self::assertSame(CurveColorModeEnum::Manual, $curve->lineColor->mode);
        self::assertSame('#FF0000', $curve->lineColor->color?->value);
        self::assertTrue($curve->isFilled);
        self::assertSame('#00ff00', $curve->areaColor?->value);
        self::assertSame(30, $curve->transparency->value);
        self::assertTrue($curve->isInverted);
        self::assertTrue($curve->isStacked);
        self::assertSame(4, $curve->order?->value);
        self::assertTrue($curve->legendValues->minimum);
        self::assertTrue($curve->legendValues->maximum);
        self::assertFalse($curve->legendValues->average);
        self::assertTrue($curve->roundMinMax);
        self::assertFalse($curve->isDefault);
        self::assertSame('note', $curve->comment?->value);
    }

    public function testItReadsTheUnsetColumnsAsLegacyDoes(): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row());

        self::assertTrue($curve->isGlobal());
        self::assertNull($curve->legend);
        self::assertSame(CurveColorModeEnum::Random, $curve->lineColor->mode);
        self::assertFalse($curve->isFilled);
        self::assertSame(80, $curve->transparency->value);
        self::assertNull($curve->order);
        self::assertFalse($curve->legendValues->average);
        self::assertNull($curve->comment);
    }

    public function testItDecodesTheQuotesLegacyEncoded(): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row([
            'name' => 'Disk &#39;C&#39;',
            'ds_legend' => 'Say &#34;hi&#34;',
            'comment' => 'It&#39;s',
        ]));

        self::assertSame("Disk 'C'", $curve->name->value);
        self::assertSame('Say "hi"', $curve->legend?->value);
        self::assertSame("It's", $curve->comment?->value);
    }

    public function testItMakesAnInvalidStoredTextValid(): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row([
            'name' => "  a\tb<c>  ",
            'ds_name' => str_repeat('m', 210),
            'ds_legend' => '   ',
            'comment' => " \n ",
        ]));

        self::assertSame('a b c', $curve->name->value);
        self::assertSame(str_repeat('m', 200), $curve->metricName->value);
        self::assertNull($curve->legend);
        self::assertNull($curve->comment);
    }

    public function testANamelessCurveIsNamedAfterItsId(): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row(['name' => null, 'ds_name' => '']));

        self::assertSame('curve_12', $curve->name->value);
        self::assertSame('curve_12', $curve->metricName->value);
    }

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function storedColors(): iterable
    {
        yield 'six digits' => ['#1e90FF', '#1e90FF'];

        yield 'surrounded by blanks' => [' #1E90FF ', '#1E90FF'];

        yield 'short form' => ['#abc', '#aabbcc'];

        yield 'short form with alpha' => ['#abcd', '#aabbcc'];

        yield 'with alpha' => ['#1E90FF80', '#1E90FF'];

        yield 'too many digits' => ['#1E90FF801', null];

        yield 'without hash' => ['1E90FF', null];

        yield 'named' => ['blue', null];

        yield 'empty' => ['', null];

        yield 'null' => [null, null];
    }

    #[DataProvider('storedColors')]
    public function testItReadsAColorOrNothing(?string $stored, ?string $expected): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row(['ds_color_area' => $stored]));

        self::assertSame($expected, $curve->areaColor?->value);
    }

    public function testAnAreaOfTheManualLineColourHasNoColourOfItsOwn(): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row(['ds_color_line_mode' => '0', 'ds_color_line' => '#ff0000', 'ds_color_area' => '#FF0000', 'ds_filled' => '1']));

        self::assertNull($curve->areaColor);
        self::assertSame('#ff0000', $curve->drawnAreaColor()?->value);
    }

    public function testAnAreaOfTheColourARandomLineKeptIsItsOwn(): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row(['ds_color_line_mode' => '1', 'ds_color_line' => '#FF0000', 'ds_color_area' => '#FF0000']));

        self::assertSame('#FF0000', $curve->areaColor?->value, 'the graphs fill it with that colour, not the one they pick');
    }

    public function testAManualLineWithoutReadableColourReadsAsRandom(): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row(['ds_color_line_mode' => '0', 'ds_color_line' => 'red']));

        self::assertSame(CurveColorModeEnum::Random, $curve->lineColor->mode);
        self::assertNull($curve->lineColor->color);
    }

    public function testARandomLineKeepsItsStoredColour(): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row(['ds_color_line_mode' => '1', 'ds_color_line' => '#123456']));

        self::assertSame(CurveColorModeEnum::Random, $curve->lineColor->mode);
        self::assertSame('#123456', $curve->lineColor->color?->value);
    }

    /**
     * @return iterable<string, array{?string, int}>
     */
    public static function storedTransparencies(): iterable
    {
        yield 'percentage' => ['10', 10];

        yield 'bounds' => ['100', 100];

        yield 'with a percent sign' => ['50%', 50];

        yield 'with a spaced percent sign' => [' 50 % ', 50];

        yield 'above 100' => ['150', 80];

        yield 'negative' => ['-1', 80];

        yield 'not a number' => ['abc', 80];

        yield 'empty' => ['', 80];
    }

    #[DataProvider('storedTransparencies')]
    public function testItReadsAnUnreadableTransparencyAsTheDefault(?string $stored, int $expected): void
    {
        self::assertSame($expected, (new GraphCurveTransformer())->transform($this->row(['ds_transparency' => $stored]))->transparency->value);
    }

    /**
     * @return iterable<string, array{int|string|null, ?int}>
     */
    public static function storedOrders(): iterable
    {
        yield 'in range' => [100, 100];

        yield 'as text' => ['7', 7];

        yield 'zero' => [0, null];

        yield 'above 100' => [101, null];

        yield 'null' => [null, null];
    }

    #[DataProvider('storedOrders')]
    public function testItReadsAnOrderOutOfRangeAsUnset(int|string|null $stored, ?int $expected): void
    {
        self::assertSame($expected, (new GraphCurveTransformer())->transform($this->row(['ds_order' => $stored]))->order?->value);
    }

    public function testAServiceWithoutItsHostReadsAsGlobal(): void
    {
        self::assertTrue((new GraphCurveTransformer())->transform($this->row(['host_id' => null, 'service_id' => 20]))->isGlobal());
        self::assertTrue((new GraphCurveTransformer())->transform($this->row(['host_id' => 10, 'service_id' => 0]))->isGlobal());
    }

    public function testTheLegendOfTheDefaultCurveIsIgnored(): void
    {
        $curve = (new GraphCurveTransformer())->transform($this->row(['default_tpl1' => '1', 'ds_legend' => 'Ignored']));

        self::assertTrue($curve->isDefault);
        self::assertNull($curve->legend);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return RowTypeAlias
     */
    private function row(array $overrides = []): array
    {
        /** @var RowTypeAlias */
        return array_merge([
            'compo_id' => '12',
            'host_id' => null,
            'service_id' => null,
            'name' => 'rta',
            'ds_name' => 'rta*',
            'ds_legend' => null,
            'ds_color_line_mode' => null,
            'ds_color_line' => null,
            'ds_filled' => null,
            'ds_color_area' => null,
            'ds_transparency' => null,
            'ds_invert' => null,
            'ds_stack' => null,
            'ds_order' => null,
            'ds_min' => null,
            'ds_max' => null,
            'ds_average' => null,
            'ds_minmax_int' => null,
            'default_tpl1' => null,
            'comment' => null,
        ], $overrides);
    }
}
