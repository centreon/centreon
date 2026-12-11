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

namespace App\Performance\Infrastructure\Legacy;

use App\Performance\Domain\Model\CurveStyle;
use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Model\MetricChart;
use App\Performance\Domain\Model\MetricSeries;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * What CentreonGraphNg returns, for the metrics asked for, as a MetricChart. Only the metrics asked for come out: any
 * other series it returns (virtual metrics, metrics of the graph template) is dropped.
 *
 * @implements TransformerInterface<array{raw: array<mixed>, requested: array<int, GraphMetric>}, MetricChart>
 */
final readonly class MetricChartTransformer implements TransformerInterface
{
    /** For a curve template that sets none. */
    private const DEFAULT_TRANSPARENCY = 80;

    /**
     * @param array{raw: array<mixed>, requested: array<int, GraphMetric>} $from what CentreonGraphNg::getGraph()
     *                                                                           returns, and the metrics asked for, by id
     *
     * @throws \InvalidArgumentException when the times are not in ascending order
     */
    public function transform(mixed $from): MetricChart
    {
        ['raw' => $raw, 'requested' => $requested] = $from;

        $times = [];
        foreach (is_array($raw['times'] ?? null) ? $raw['times'] : [] as $time) {
            if (is_numeric($time)) {
                $times[] = (int) $time;
            }
        }

        $series = [];
        foreach (is_array($raw['metrics'] ?? null) ? $raw['metrics'] : [] as $rawMetric) {
            if (! is_array($rawMetric)) {
                continue;
            }
            // a virtual metric is computed from stored ones by CentreonGraphNg: never one the user asked for
            if (($rawMetric['virtual'] ?? null) !== 0) {
                continue;
            }
            $metric = $requested[$this->toInt($rawMetric['metric_id'] ?? null)] ?? null;
            if ($metric instanceof GraphMetric) {
                $series[] = $this->createSeries($metric, $rawMetric, count($times));
            }
        }

        $global = is_array($raw['global'] ?? null) ? $raw['global'] : [];

        return new MetricChart(
            base: $this->toInt($global['base'] ?? null) === 1024 ? 1024 : MetricChart::DEFAULT_BASE,
            times: $times,
            series: $series,
        );
    }

    /**
     * One value per time step: values past the last step are dropped, missing ones are null.
     *
     * @param array<mixed> $raw a metric as CentreonGraphNg returns it
     */
    private function createSeries(GraphMetric $metric, array $raw, int $steps): MetricSeries
    {
        $values = [];
        $rawValues = is_array($raw['data'] ?? null) ? array_values($raw['data']) : [];
        for ($step = 0; $step < $steps; $step++) {
            $values[] = $this->toFloat($rawValues[$step] ?? null);
        }

        return new MetricSeries(
            metric: $metric,
            style: $this->createStyle(is_array($raw['ds_data'] ?? null) ? $raw['ds_data'] : []),
            values: $values,
            minimum: $this->toFloat($raw['minimum_value'] ?? null),
            maximum: $this->toFloat($raw['maximum_value'] ?? null),
            average: $this->toFloat($raw['average_value'] ?? null),
            last: $this->toFloat($raw['last_value'] ?? null),
            warningHigh: $this->toFloat($raw['warn'] ?? null),
            warningLow: $this->toFloat($raw['warn_low'] ?? null),
            criticalHigh: $this->toFloat($raw['crit'] ?? null),
            criticalLow: $this->toFloat($raw['crit_low'] ?? null),
        );
    }

    /**
     * @param array<mixed> $dsData the curve template applied to the metric
     */
    private function createStyle(array $dsData): CurveStyle
    {
        $filled = $this->isFlagSet($dsData['ds_filled'] ?? null);
        $transparency = $this->toInt($dsData['ds_transparency'] ?? null) ?? self::DEFAULT_TRANSPARENCY;
        $legend = $dsData['ds_legend'] ?? null;

        return new CurveStyle(
            lineColor: $this->toHexColor($dsData['ds_color_line'] ?? null),
            areaColor: $filled ? $this->toHexColor($dsData['ds_color_area'] ?? null) : null,
            filled: $filled,
            inverted: $this->isFlagSet($dsData['ds_invert'] ?? null),
            stacked: $this->isFlagSet($dsData['ds_stack'] ?? null),
            order: $this->toInt($dsData['ds_order'] ?? null),
            transparency: max(0, min(100, $transparency)),
            legend: is_string($legend) && trim($legend) !== '' ? trim($legend) : null,
        );
    }

    /**
     * Curve template flags are '0' / '1' strings in the database, but CentreonGraphNg's defaults may be integers.
     */
    private function isFlagSet(mixed $value): bool
    {
        return in_array($value, ['1', 1, true], true);
    }

    private function toHexColor(mixed $value): ?string
    {
        return is_string($value) && CurveStyle::isHexColor($value) ? $value : null;
    }

    private function toFloat(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }
        $float = (float) $value;

        return is_finite($float) ? $float : null;
    }

    private function toInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
