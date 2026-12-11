<?php

/*
 * Copyright 2005 - 2026 Centreon (https://www.centreon.com/)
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

namespace Tests\App\Performance\Infrastructure\Double;

use App\Performance\Domain\Model\CurveStyle;
use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Model\MetricChart;
use App\Performance\Domain\Model\MetricSeries;
use App\Performance\Domain\Model\TimeWindow;
use App\Performance\Domain\Repository\MetricSeriesReader;
use App\Security\Domain\Aggregate\ActingUser;

/**
 * Stands in for rrdtool, which the test runners do not have: three time steps over the window, each series
 * valued with its metric id, returned in reverse order to prove the API restores the requested one.
 */
final class FakeMetricSeriesReader implements MetricSeriesReader
{
    public const STEPS = 3;

    public function read(ActingUser $actor, array $metrics, TimeWindow $window): MetricChart
    {
        $start = $window->start->getTimestamp();
        $step = intdiv($window->end->getTimestamp() - $start, self::STEPS);
        $times = [$start, $start + $step, $start + 2 * $step];

        return new MetricChart(
            base: MetricChart::DEFAULT_BASE,
            times: $times,
            series: array_reverse(array_map(
                static fn (GraphMetric $metric): MetricSeries => new MetricSeries(
                    metric: $metric,
                    style: new CurveStyle('#2E68AA', null, false, false, false, null, 80, null),
                    values: [(float) $metric->id, null, (float) $metric->id],
                    minimum: (float) $metric->id,
                    maximum: (float) $metric->id,
                    average: (float) $metric->id,
                    last: (float) $metric->id,
                    warningHigh: 80.0,
                    warningLow: null,
                    criticalHigh: 90.0,
                    criticalLow: null,
                ),
                $metrics,
            )),
        );
    }
}
