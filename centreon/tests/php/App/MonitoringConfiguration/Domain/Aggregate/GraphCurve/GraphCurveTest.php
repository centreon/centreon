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
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveLegend;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\HexColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\LegendValues;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\Transparency;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\Shared\Domain\Exception\MissingIdException;
use PHPUnit\Framework\TestCase;

final class GraphCurveTest extends TestCase
{
    public function testANewCurveTakesTheLegacyDefaults(): void
    {
        $curve = new GraphCurve(null, new GraphCurveName('Traffic'), new GraphCurveMetricName('traffic_*'));

        self::assertTrue($curve->isGlobal());
        self::assertNull($curve->legend);
        self::assertSame(CurveColorModeEnum::Random, $curve->lineColor->mode);
        self::assertNull($curve->lineColor->color);
        self::assertFalse($curve->isFilled);
        self::assertNull($curve->areaColor);
        self::assertSame(80, $curve->transparency->value);
        self::assertFalse($curve->isInverted);
        self::assertFalse($curve->isStacked);
        self::assertNull($curve->order);
        self::assertEquals(LegendValues::default(), $curve->legendValues);
        self::assertFalse($curve->roundMinMax);
        self::assertFalse($curve->isDefault);
        self::assertNull($curve->comment);

        $this->expectException(MissingIdException::class);
        $curve->id();
    }

    public function testTheDefaultCurveHasNoLegend(): void
    {
        $curve = $this->curve(legend: new GraphCurveLegend('Inbound'), isDefault: true);

        self::assertNull($curve->legend);
    }

    public function testAFilledAreaWithoutColourTakesTheLineColour(): void
    {
        $curve = $this->curve(lineColor: CurveLineColor::manual(new HexColor('#FF0000')), isFilled: true);

        self::assertSame('#FF0000', $curve->areaColor?->value);
    }

    public function testAFilledAreaOfARandomLineKeepsNoColour(): void
    {
        $curve = $this->curve(lineColor: CurveLineColor::random(new HexColor('#FF0000')), isFilled: true);

        self::assertNull($curve->areaColor, 'the graphs fill it with the colour they pick');
    }

    public function testAFilledAreaKeepsItsOwnColour(): void
    {
        $curve = $this->curve(lineColor: CurveLineColor::manual(new HexColor('#FF0000')), isFilled: true, areaColor: new HexColor('#00FF00'));

        self::assertSame('#00FF00', $curve->areaColor?->value);
    }

    public function testAnUnfilledAreaKeepsNoColourOfItsOwn(): void
    {
        $curve = $this->curve(lineColor: CurveLineColor::manual(new HexColor('#FF0000')));

        self::assertNull($curve->areaColor);
    }

    public function testItComparesScopes(): void
    {
        $global = $this->curve();
        $onPing = $this->curve(service: $this->pair(1, 2));

        self::assertTrue($global->hasSameScopeAs($this->curve()));
        self::assertFalse($global->hasSameScopeAs($onPing));
        self::assertFalse($onPing->hasSameScopeAs($global));
        self::assertTrue($onPing->hasSameScopeAs($this->curve(service: $this->pair(1, 2))));
        self::assertFalse($onPing->hasSameScopeAs($this->curve(service: $this->pair(1, 3))));
        self::assertFalse($onPing->hasSameScopeAs($this->curve(service: $this->pair(4, 2))));
    }

    public function testWithReplacesOnlyWhatIsProvided(): void
    {
        $curve = $this->curve(legend: new GraphCurveLegend('Inbound'), comment: new GraphCurveComment('note'));

        $changed = $curve->with(
            name: new GraphCurveName('Renamed'),
            service: $this->pair(3, 4),
            legend: null,
            order: new CurveOrder(5),
        );

        self::assertSame(12, $changed->id()->value);
        self::assertSame('Renamed', $changed->name->value);
        self::assertSame('traffic_in', $changed->metricName->value);
        self::assertSame(4, $changed->service?->serviceId->value);
        self::assertNull($changed->legend);
        self::assertSame(5, $changed->order?->value);
        self::assertSame('note', $changed->comment?->value);
        self::assertSame('Inbound', $curve->legend?->value, 'the original curve is left as it was');
    }

    public function testWithKeepsTheDefaultFlagAndItsMissingLegend(): void
    {
        $default = $this->curve(isDefault: true);

        $changed = $default->with(legend: new GraphCurveLegend('ignored'));

        self::assertTrue($changed->isDefault);
        self::assertNull($changed->legend);
    }

    public function testMakingACurveTheDefaultClearsItsLegend(): void
    {
        $curve = $this->curve(legend: new GraphCurveLegend('Inbound'));

        $default = $curve->makeDefault();

        self::assertTrue($default->isDefault);
        self::assertNull($default->legend);
        self::assertSame(12, $default->id()->value);
        self::assertFalse($default->withdrawDefault()->isDefault);
    }

    public function testACopyKeepsEverySettingButTheNameIdAndDefaultFlag(): void
    {
        $curve = $this->curve(
            service: $this->pair(1, 2),
            lineColor: CurveLineColor::manual(new HexColor('#FF0000')),
            isFilled: true,
            areaColor: new HexColor('#00FF00'),
            transparency: new Transparency(10),
            isInverted: true,
            isStacked: true,
            order: new CurveOrder(3),
            legendValues: new LegendValues(true, true, false),
            roundMinMax: true,
            isDefault: true,
            comment: new GraphCurveComment('note'),
        );

        $copy = $curve->duplicate(new GraphCurveName('Traffic_1'));

        self::assertSame('Traffic_1', $copy->name->value);
        self::assertFalse($copy->isDefault);
        self::assertEquals($curve->metricName, $copy->metricName);
        self::assertEquals($curve->service, $copy->service);
        self::assertEquals($curve->lineColor, $copy->lineColor);
        self::assertTrue($copy->isFilled);
        self::assertSame('#00FF00', $copy->areaColor?->value);
        self::assertSame(10, $copy->transparency->value);
        self::assertTrue($copy->isInverted);
        self::assertTrue($copy->isStacked);
        self::assertSame(3, $copy->order?->value);
        self::assertEquals($curve->legendValues, $copy->legendValues);
        self::assertTrue($copy->roundMinMax);
        self::assertSame('note', $copy->comment?->value);

        $this->expectException(MissingIdException::class);
        $copy->id();
    }

    private function curve(
        ?HostServicePair $service = null,
        ?GraphCurveLegend $legend = null,
        CurveLineColor $lineColor = new CurveLineColor(CurveColorModeEnum::Random, null),
        bool $isFilled = false,
        ?HexColor $areaColor = null,
        Transparency $transparency = new Transparency(80),
        bool $isInverted = false,
        bool $isStacked = false,
        ?CurveOrder $order = null,
        LegendValues $legendValues = new LegendValues(false, false, true),
        bool $roundMinMax = false,
        bool $isDefault = false,
        ?GraphCurveComment $comment = null,
    ): GraphCurve {
        return new GraphCurve(
            id: new GraphCurveId(12),
            name: new GraphCurveName('Traffic'),
            metricName: new GraphCurveMetricName('traffic_in'),
            service: $service,
            legend: $legend,
            lineColor: $lineColor,
            isFilled: $isFilled,
            areaColor: $areaColor,
            transparency: $transparency,
            isInverted: $isInverted,
            isStacked: $isStacked,
            order: $order,
            legendValues: $legendValues,
            roundMinMax: $roundMinMax,
            isDefault: $isDefault,
            comment: $comment,
        );
    }

    private function pair(int $hostId, int $serviceId): HostServicePair
    {
        return new HostServicePair(new HostId($hostId), new ServiceId($serviceId));
    }
}
