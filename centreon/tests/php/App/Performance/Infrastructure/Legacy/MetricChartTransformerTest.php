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

namespace Tests\App\Performance\Infrastructure\Legacy;

use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Model\GraphService;
use App\Performance\Infrastructure\Legacy\MetricChartTransformer;
use PHPUnit\Framework\TestCase;

/**
 * The output of CentreonGraphNg as a chart: only the metrics asked for, one value per time step.
 */
final class MetricChartTransformerTest extends TestCase
{
    public function testOnlyTheMetricsAskedForComeOutWithOneValuePerTimeStep(): void
    {
        $chart = (new MetricChartTransformer())->transform([
            'raw' => [
                'global' => ['base' => 1024],
                'times' => [100, '200', 300],
                'metrics' => [
                    $this->rawMetric(1, ['1.5', 'NaN', INF, 4.0]),
                    // a virtual metric, and one that was not asked for
                    $this->rawMetric(1, [9.0, 9.0, 9.0], virtual: 1),
                    $this->rawMetric(2, [9.0, 9.0, 9.0]),
                    $this->rawMetric(3, [7.0]),
                    'not a metric',
                ],
            ],
            'requested' => [1 => $this->metric(1), 3 => $this->metric(3)],
        ]);

        self::assertSame(1024, $chart->base);
        self::assertSame([100, 200, 300], $chart->times);
        self::assertSame([1, 3], array_map(static fn ($series): int => $series->metric->id, $chart->series));
        // past the last step dropped, NaN and infinite values null, missing steps null
        self::assertSame([1.5, null, null], $chart->series[0]->values);
        self::assertSame([7.0, null, null], $chart->series[1]->values);
        self::assertSame(80.0, $chart->series[0]->warningHigh);
        self::assertNull($chart->series[0]->warningLow);
    }

    public function testTheCurveTemplateIsReadWhateverTheTypeOfItsFlags(): void
    {
        $chart = (new MetricChartTransformer())->transform([
            'raw' => [
                'times' => [100],
                'metrics' => [
                    $this->rawMetric(1, [1.0], [
                        'ds_filled' => '1',
                        'ds_stack' => 1,
                        'ds_invert' => '0',
                        'ds_color_line' => '#112233',
                        'ds_color_area' => 'not a color',
                        'ds_transparency' => 250,
                        'ds_legend' => '  Round trip  ',
                    ]),
                ],
            ],
            'requested' => [1 => $this->metric(1)],
        ]);

        $style = $chart->series[0]->style;
        self::assertTrue($style->filled);
        self::assertTrue($style->stacked);
        self::assertFalse($style->inverted);
        self::assertSame('#112233', $style->lineColor);
        self::assertNull($style->areaColor);
        self::assertSame(100, $style->transparency);
        self::assertSame('Round trip', $style->legend);
        self::assertSame(1000, $chart->base);
    }

    public function testTimeStepsOutOfOrderAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new MetricChartTransformer())->transform(['raw' => ['times' => [200, 100], 'metrics' => []], 'requested' => []]);
    }

    /**
     * @param list<mixed> $data
     * @param array<string, mixed> $dsData
     *
     * @return array<string, mixed>
     */
    private function rawMetric(int $metricId, array $data, array $dsData = [], int $virtual = 0): array
    {
        return [
            'metric_id' => (string) $metricId,
            'virtual' => $virtual,
            'data' => $data,
            'ds_data' => $dsData,
            'warn' => '80',
            'warn_low' => null,
        ];
    }

    private function metric(int $id): GraphMetric
    {
        return new GraphMetric($id, "metric-{$id}", 'ms', new GraphService(1, 1, 'host', 1, 'service'));
    }
}
