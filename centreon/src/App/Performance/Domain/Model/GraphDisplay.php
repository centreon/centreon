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

namespace App\Performance\Domain\Model;

use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use Webmozart\Assert\Assert;

/**
 * How a saved graph is drawn: its sampling, the way of the whole chart, and the metrics drawn another way.
 */
final readonly class GraphDisplay
{
    /**
     * @param SamplingIntervalEnum $interval the sampling of the curves drawn as lines or areas
     * @param SamplingIntervalEnum $barInterval the sampling of the curves drawn as bars, Auto meaning one fit for the
     *                                          period on display
     * @param DisplayTypeEnum $type how every metric is drawn, unless $series says otherwise
     * @param list<SeriesDisplay> $series at most one per metric
     * @param bool $showThresholds whether the warning and critical thresholds are drawn
     */
    public function __construct(
        public SamplingIntervalEnum $interval,
        public SamplingIntervalEnum $barInterval,
        public SamplingAggregationEnum $aggregation,
        public DisplayTypeEnum $type,
        public CurveInterpolationEnum $curve,
        public array $series,
        public bool $showThresholds = false,
    ) {
        Assert::isList($series);
        // no more entries than a graph has metrics
        Assert::maxCount($series, MetricCatalogCriteria::MAX_IDS_PER_FILTER);
        Assert::uniqueValues($this->metricIds(), 'A metric is drawn one way only.');
    }

    /**
     * @return list<int>
     */
    public function metricIds(): array
    {
        return array_map(static fn (SeriesDisplay $series): int => $series->metricId, $this->series);
    }

    /**
     * The same display without the ways of drawing metrics the graph no longer has.
     *
     * @param list<int> $metricIds
     */
    public function keepingSeriesOf(array $metricIds): self
    {
        return new self(
            $this->interval,
            $this->barInterval,
            $this->aggregation,
            $this->type,
            $this->curve,
            array_values(array_filter(
                $this->series,
                static fn (SeriesDisplay $series): bool => in_array($series->metricId, $metricIds, true),
            )),
            $this->showThresholds,
        );
    }
}
