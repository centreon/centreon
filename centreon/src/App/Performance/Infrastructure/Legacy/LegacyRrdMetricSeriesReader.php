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
use App\Performance\Domain\Model\MetricSeries;
use App\Performance\Domain\Model\TimeWindow;
use App\Performance\Domain\Repository\MetricSeriesReader;
use App\Security\Domain\Aggregate\ActingUser;
use Psr\Log\LoggerInterface;

/**
 * Bridge to the legacy CentreonGraphNg, isolated under Infrastructure/Legacy so a native RRD reader can replace it.
 *
 * CentreonGraphNg is what Resource Status and dashboards draw from: it applies the curve templates and asks rrdtool
 * for every metric in one run, so all series share the same time steps and a metric looks the same on every page.
 *
 * Only metric ids already scoped to the acting user reach CentreonGraphNg, which loads a metric by its id alone. Its
 * output is then matched back to those metrics, see CentreonGraphNgOutput.
 */
final readonly class LegacyRrdMetricSeriesReader implements MetricSeriesReader
{
    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    public function read(ActingUser $actor, array $metrics, TimeWindow $window): MetricChart
    {
        /** @var array<int, GraphMetric> $requested */
        $requested = [];
        foreach ($metrics as $metric) {
            $requested[$metric->id] = $metric;
        }
        $context = [
            'metric_ids' => array_keys($requested),
            'start' => $window->start->getTimestamp(),
            'end' => $window->end->getTimestamp(),
        ];

        try {
            $graph = new \CentreonGraphNg($actor->userId->value);
            // The metrics may come from several services: no single graph template is applied.
            $graph->setMultipleServices(1);
            foreach (array_keys($requested) as $metricId) {
                $graph->addMetric($metricId);
            }
            $raw = $graph->getGraph($window->start->getTimestamp(), $window->end->getTimestamp());
        } catch (\Throwable $exception) {
            $this->logger->error('Reading performance data through rrdtool failed', $context + ['exception' => $exception]);

            throw new MetricSeriesUnavailableException($exception);
        }

        if (! is_array($raw)) {
            $this->logger->error('rrdtool returned no performance data', $context + ['result_type' => get_debug_type($raw)]);

            throw new MetricSeriesUnavailableException();
        }

        try {
            $chart = CentreonGraphNgOutput::toChart($raw, $requested);
        } catch (\InvalidArgumentException $exception) {
            $this->logger->error('rrdtool returned performance data that cannot be read', $context + ['exception' => $exception]);

            throw new MetricSeriesUnavailableException($exception);
        }

        // rrdtool always returns the time steps of the window: none means it failed without saying so.
        if ($chart->times === []) {
            $this->logger->error('rrdtool returned no time steps for the window', $context);

            throw new MetricSeriesUnavailableException();
        }

        $returned = array_map(static fn (MetricSeries $series): int => $series->metric->id, $chart->series);
        $missing = array_values(array_diff(array_keys($requested), $returned));
        if ($missing !== []) {
            // typically a metric without an RRD file yet: it is left out of the chart
            $this->logger->warning('Some metrics have no performance data', $context + ['missing_metric_ids' => $missing]);
        }

        return $chart;
    }
}
