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

use Webmozart\Assert\Assert;

/**
 * Turns a chart into one point per time bucket, for bars of an hour, a day or a week.
 *
 * Buckets of 5 minutes and of an hour start on multiples of their length since the Unix epoch; buckets of a day
 * start at midnight in the time zone, and buckets of a week on Monday at midnight, daylight saving changes
 * included. A bucket keeps its true start, even before the start of the time window.
 *
 * Only the drawn values are resampled: the statistics of each series stay those of the full resolution.
 */
final readonly class Sampling
{
    public function __construct(
        public SamplingIntervalEnum $interval,
        public SamplingAggregationEnum $aggregation,
        public \DateTimeZone $timezone,
    ) {
    }

    public static function none(): self
    {
        return new self(SamplingIntervalEnum::Auto, SamplingAggregationEnum::Average, new \DateTimeZone('UTC'));
    }

    /**
     * Whether the chart is resampled at all: not when its own steps are already as wide as the buckets.
     */
    public function appliesTo(MetricChart $chart): bool
    {
        $bucketLength = $this->interval->seconds();
        $nativeStep = $this->stepOf($chart->times);

        return $bucketLength !== null && $nativeStep !== null && $bucketLength > $nativeStep;
    }

    public function resample(MetricChart $chart): MetricChart
    {
        if (! $this->appliesTo($chart)) {
            return $chart;
        }

        /** @var array<int, list<int>> $positionsByBucket */
        $positionsByBucket = [];
        foreach ($chart->times as $position => $time) {
            $positionsByBucket[$this->bucketStart($time)][] = $position;
        }
        ksort($positionsByBucket);

        $series = [];
        foreach ($chart->series as $oneSeries) {
            $values = [];
            foreach ($positionsByBucket as $positions) {
                $values[] = $this->aggregate($oneSeries->values, $positions);
            }
            $series[] = new MetricSeries(
                metric: $oneSeries->metric,
                style: $oneSeries->style,
                values: $values,
                minimum: $oneSeries->minimum,
                maximum: $oneSeries->maximum,
                average: $oneSeries->average,
                last: $oneSeries->last,
                warningHigh: $oneSeries->warningHigh,
                warningLow: $oneSeries->warningLow,
                criticalHigh: $oneSeries->criticalHigh,
                criticalLow: $oneSeries->criticalLow,
            );
        }

        return new MetricChart($chart->base, array_keys($positionsByBucket), $series);
    }

    /**
     * The seconds between two points of the chart once resampled: the nominal bucket length, or the chart's own
     * step when it is not resampled; null with fewer than two points.
     */
    public function stepAfterResampling(MetricChart $chart): ?int
    {
        $resampled = $this->resample($chart);
        if (count($resampled->times) < 2) {
            return null;
        }

        return $this->appliesTo($chart) ? $this->interval->seconds() : $this->stepOf($chart->times);
    }

    /**
     * @param list<int> $times
     */
    private function stepOf(array $times): ?int
    {
        return count($times) < 2 ? null : $times[1] - $times[0];
    }

    private function bucketStart(int $time): int
    {
        $length = $this->interval->seconds();
        Assert::notNull($length);

        if (! $this->interval->alignsOnLocalDay()) {
            return $time - $time % $length;
        }

        $day = (new \DateTimeImmutable('@' . $time))->setTimezone($this->timezone)->setTime(0, 0);
        if ($this->interval === SamplingIntervalEnum::OneWeek) {
            $daysSinceMonday = (int) $day->format('N') - 1;

            return $day->modify("-{$daysSinceMonday} days")->setTime(0, 0)->getTimestamp();
        }
        if ($this->interval === SamplingIntervalEnum::OneDay) {
            return $day->getTimestamp();
        }

        // a few hours from local midnight
        $sinceMidnight = $time - $day->getTimestamp();

        return $day->getTimestamp() + $sinceMidnight - $sinceMidnight % $length;
    }

    /**
     * @param list<float|null> $values
     * @param list<int> $positions
     */
    private function aggregate(array $values, array $positions): ?float
    {
        $known = [];
        foreach ($positions as $position) {
            $value = $values[$position] ?? null;
            if ($value !== null) {
                $known[] = $value;
            }
        }

        return $known === [] ? null : $this->aggregation->aggregate($known);
    }
}
