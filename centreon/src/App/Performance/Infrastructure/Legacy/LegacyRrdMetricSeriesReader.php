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

use App\Performance\Domain\Exception\MetricSeriesUnavailableException;
use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Model\MetricChart;
use App\Performance\Domain\Model\TimeWindow;
use App\Performance\Domain\Repository\MetricSeriesReader;
use App\Security\Domain\Aggregate\ActingUser;

/**
 * Bridge to the legacy CentreonGraphNg, isolated under Infrastructure/Legacy so a native RRD reader can replace it.
 *
 * Only metric ids already scoped to the acting user reach CentreonGraphNg, which loads a metric by its id alone.
 * Its output is then matched back to those metrics: a series that was not asked for is never returned.
 *
 * A metric without an RRD file yet is left out by CentreonGraphNg: it is missing from the chart, and a chart of such
 * metrics only is empty. Anything else rrdtool does not answer is a 503, whose cause is chained for the logs: this
 * reader does not log, the failure is logged once where it is handled.
 */
final readonly class LegacyRrdMetricSeriesReader implements MetricSeriesReader
{
    public function __construct(
        private RrdGraphSource $source,
        private MetricChartTransformer $transformer,
    ) {
    }

    public function read(ActingUser $actor, array $metrics, TimeWindow $window): MetricChart
    {
        /** @var array<int, GraphMetric> $requested */
        $requested = [];
        foreach ($metrics as $metric) {
            $requested[$metric->id] = $metric;
        }
        $metricIds = array_keys($requested);
        $start = $window->start->getTimestamp();
        $end = $window->end->getTimestamp();
        // names the metrics and the window in the chained causes, for the logs
        $about = sprintf('metrics %s from %d to %d', implode(', ', $metricIds), $start, $end);

        try {
            $raw = $this->source->read($actor->userId->value, $metricIds, $start, $end);
        } catch (\Throwable $exception) {
            throw new MetricSeriesUnavailableException(
                new \RuntimeException(sprintf('Reading %s through rrdtool failed.', $about), 0, $exception),
            );
        }

        if (! is_array($raw)) {
            throw new MetricSeriesUnavailableException(new \UnexpectedValueException(
                sprintf('rrdtool returned %s instead of the data of %s.', get_debug_type($raw), $about),
            ));
        }

        try {
            $chart = $this->transformer->transform(['raw' => $raw, 'requested' => $requested]);
        } catch (\InvalidArgumentException $exception) {
            throw new MetricSeriesUnavailableException(new \UnexpectedValueException(
                sprintf('rrdtool returned data of %s that cannot be read.', $about),
                0,
                $exception,
            ));
        }

        // none of the metrics has an RRD file yet: nothing to draw, nothing failed
        if ($chart->series === []) {
            return new MetricChart($chart->base, [], []);
        }

        // rrdtool always returns the time steps of the window: none means it failed without saying so
        if ($chart->times === []) {
            throw new MetricSeriesUnavailableException(new \UnexpectedValueException(
                sprintf('rrdtool returned no time steps for %s.', $about),
            ));
        }

        return $chart;
    }
}
