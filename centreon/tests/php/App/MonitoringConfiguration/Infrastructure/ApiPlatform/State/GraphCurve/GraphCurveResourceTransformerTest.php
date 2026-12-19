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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve;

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
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveLegendValuesOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveServiceOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\GraphCurveResourceTransformer;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\GraphCurveView;
use PHPUnit\Framework\TestCase;

final class GraphCurveResourceTransformerTest extends TestCase
{
    public function testItMapsEverySetting(): void
    {
        $curve = new GraphCurve(
            id: new GraphCurveId(12),
            name: new GraphCurveName('rta'),
            metricName: new GraphCurveMetricName('rta*'),
            service: new HostServicePair(new HostId(10), new ServiceId(20)),
            legend: new GraphCurveLegend('Round trip'),
            lineColor: CurveLineColor::manual(new HexColor('#FF0000')),
            isFilled: true,
            areaColor: new HexColor('#00FF00'),
            transparency: new Transparency(5),
            isInverted: true,
            isStacked: true,
            order: new CurveOrder(3),
            legendValues: new LegendValues(true, false, true),
            roundMinMax: true,
            comment: new GraphCurveComment('note'),
        );

        $resource = (new GraphCurveResourceTransformer())->transform(new GraphCurveView($curve, 'web', 'ping'));

        self::assertEquals(new GraphCurveResource(
            id: 12,
            name: 'rta',
            metricName: 'rta*',
            service: new GraphCurveServiceOutput(10, 20, 'web', 'ping'),
            legend: 'Round trip',
            colorMode: CurveColorModeEnum::Manual,
            lineColor: '#FF0000',
            isFilled: true,
            areaColor: '#00FF00',
            transparency: 5,
            isInverted: true,
            isStacked: true,
            order: 3,
            legendValues: new GraphCurveLegendValuesOutput(true, false, true),
            roundMinMax: true,
            isDefault: false,
            comment: 'note',
        ), $resource);
    }

    public function testAGlobalCurveHasNoService(): void
    {
        $curve = new GraphCurve(new GraphCurveId(1), new GraphCurveName('Default'), new GraphCurveMetricName('Default'), isDefault: true);

        $resource = (new GraphCurveResourceTransformer())->transform(new GraphCurveView($curve));

        self::assertNull($resource->service);
        self::assertNull($resource->lineColor);
        self::assertSame(CurveColorModeEnum::Random, $resource->colorMode);
        self::assertTrue($resource->isDefault);
    }
}
