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

/**
 * Turns what CentreonGraphNg returns into a MetricChart. Only the metrics asked for come out: any other series it
 * returns (virtual metrics, metrics of the graph template) is dropped.
 */
final readonly class CentreonGraphNgOutput
{
    private const DEFAULT_TRANSPARENCY = 80;

    /**
     * @param array<mixed> $raw what CentreonGraphNg::getGraph() returns
     * @param array<int, GraphMetric> $requested the metrics asked for, by id
     *
     * @throws \InvalidArgumentException when the times are not in ascending order
     */
    public static function toChart(array $raw, array $requested): MetricChart
    {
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
            if (($rawMetric['virtual'] ?? null) !== 0) {
                continue;
            }
            $metric = $requested[self::toInt($rawMetric['metric_id'] ?? null)] ?? null;
            if ($metric instanceof GraphMetric) {
                $series[] = self::createSeries($metric, $rawMetric, count($times));
            }
        }

        $global = is_array($raw['global'] ?? null) ? $raw['global'] : [];

        return new MetricChart(
            base: self::toInt($global['base'] ?? null) === 1024 ? 1024 : MetricChart::DEFAULT_BASE,
            times: $times,
            series: $series,
        );
    }

    /**
     * One value per time step: values past the last step are dropped, missing ones are null.
     *
     * @param array<mixed> $raw a metric as CentreonGraphNg returns it
     */
    private static function createSeries(GraphMetric $metric, array $raw, int $steps): MetricSeries
    {
        $values = [];
        $rawValues = is_array($raw['data'] ?? null) ? array_values($raw['data']) : [];
        for ($step = 0; $step < $steps; $step++) {
            $values[] = self::toFloat($rawValues[$step] ?? null);
        }

        return new MetricSeries(
            metric: $metric,
            style: self::createStyle(is_array($raw['ds_data'] ?? null) ? $raw['ds_data'] : []),
            values: $values,
            minimum: self::toFloat($raw['minimum_value'] ?? null),
            maximum: self::toFloat($raw['maximum_value'] ?? null),
            average: self::toFloat($raw['average_value'] ?? null),
            last: self::toFloat($raw['last_value'] ?? null),
            warningHigh: self::toFloat($raw['warn'] ?? null),
            warningLow: self::toFloat($raw['warn_low'] ?? null),
            criticalHigh: self::toFloat($raw['crit'] ?? null),
            criticalLow: self::toFloat($raw['crit_low'] ?? null),
        );
    }

    /**
     * @param array<mixed> $dsData the curve template applied to the metric
     */
    private static function createStyle(array $dsData): CurveStyle
    {
        $filled = self::isFlagSet($dsData['ds_filled'] ?? null);
        $transparency = self::toInt($dsData['ds_transparency'] ?? null) ?? self::DEFAULT_TRANSPARENCY;
        $legend = $dsData['ds_legend'] ?? null;

        return new CurveStyle(
            lineColor: self::toHexColor($dsData['ds_color_line'] ?? null),
            areaColor: $filled ? self::toHexColor($dsData['ds_color_area'] ?? null) : null,
            filled: $filled,
            inverted: self::isFlagSet($dsData['ds_invert'] ?? null),
            stacked: self::isFlagSet($dsData['ds_stack'] ?? null),
            order: self::toInt($dsData['ds_order'] ?? null),
            transparency: max(0, min(100, $transparency)),
            legend: is_string($legend) && trim($legend) !== '' ? trim($legend) : null,
        );
    }

    /**
     * Curve template flags are '0' / '1' strings in the database, but CentreonGraphNg's defaults may be integers.
     */
    private static function isFlagSet(mixed $value): bool
    {
        return in_array($value, ['1', 1, true], true);
    }

    private static function toHexColor(mixed $value): ?string
    {
        return is_string($value) && CurveStyle::isHexColor($value) ? $value : null;
    }

    private static function toFloat(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }
        $float = (float) $value;

        return is_finite($float) ? $float : null;
    }

    private static function toInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
