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

namespace Tests\App\Performance\Domain\Model;

use App\Performance\Domain\Model\CurveStyle;
use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Model\GraphService;
use App\Performance\Domain\Model\MetricChart;
use App\Performance\Domain\Model\MetricSeries;
use App\Performance\Domain\Model\Sampling;
use App\Performance\Domain\Model\SamplingAggregationEnum;
use App\Performance\Domain\Model\SamplingIntervalEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Resampling to time buckets: aggregation, missing values, and bucket alignment on the clock of the time zone,
 * across daylight saving changes and in zones off the hour.
 */
final class SamplingTest extends TestCase
{
    private const HOUR = 3600;

    /** 2026-12-09T08:00:00Z */
    private const MORNING = 1_765_267_200;

    /**
     * @param list<float|null> $expected
     */
    #[DataProvider('aggregations')]
    public function testFiveMinuteStepsAreCombinedPerHour(SamplingAggregationEnum $aggregation, array $expected): void
    {
        // 08:00 … 09:55, then 10:00: three buckets of an hour
        $times = array_map(static fn (int $step): int => self::MORNING + 300 * $step, range(0, 24));
        $values = array_map(static fn (int $step): ?float => $step < 12 ? (float) $step : null, range(0, 24));
        $chart = $this->chart($times, $values);

        $sampling = new Sampling(SamplingIntervalEnum::OneHour, $aggregation, new \DateTimeZone('UTC'));
        $resampled = $sampling->resample($chart);

        self::assertSame([self::MORNING, self::MORNING + self::HOUR, self::MORNING + 2 * self::HOUR], $resampled->times);
        self::assertSame($expected, $resampled->series[0]->values);
        self::assertSame(self::HOUR, $sampling->stepAfterResampling($chart));
    }

    /**
     * @return iterable<string, array{SamplingAggregationEnum, list<float|null>}>
     */
    public static function aggregations(): iterable
    {
        // the first hour holds 0 … 11, the others nothing but missing values
        yield 'average' => [SamplingAggregationEnum::Average, [5.5, null, null]];

        yield 'minimum' => [SamplingAggregationEnum::Minimum, [0.0, null, null]];

        yield 'maximum' => [SamplingAggregationEnum::Maximum, [11.0, null, null]];
    }

    public function testMissingValuesAreLeftOutOfTheirBucket(): void
    {
        $chart = $this->chart([self::MORNING, self::MORNING + 300, self::MORNING + 600], [null, 4.0, 2.0]);

        $resampled = $this->sampling(SamplingIntervalEnum::OneHour)->resample($chart);

        self::assertSame([3.0], $resampled->series[0]->values);
    }

    public function testTheStatisticsOfASeriesStayThoseOfTheFullResolution(): void
    {
        $chart = $this->chart([self::MORNING, self::MORNING + 300], [1.0, 9.0]);

        $resampled = $this->sampling(SamplingIntervalEnum::OneHour)->resample($chart);

        self::assertSame([5.0], $resampled->series[0]->values);
        self::assertSame([1.0, 9.0, 5.0], [$resampled->series[0]->minimum, $resampled->series[0]->maximum, $resampled->series[0]->average]);
    }

    public function testDaysStartAtMidnightInTheTimeZoneAcrossADaylightSavingChange(): void
    {
        // Paris leaves summer time on 2026-10-25 at 03:00: that day lasts 25 hours
        $paris = new \DateTimeZone('Europe/Paris');
        $localTime = static fn (string $time): int => (new \DateTimeImmutable($time, $paris))->getTimestamp();
        $times = [$localTime('2026-10-24 23:30'), $localTime('2026-10-25 00:30'), $localTime('2026-10-25 23:30'), $localTime('2026-10-26 00:30')];
        $chart = $this->chart($times, [1.0, 2.0, 4.0, 8.0]);

        $sampling = new Sampling(SamplingIntervalEnum::OneDay, SamplingAggregationEnum::Average, $paris);
        $resampled = $sampling->resample($chart);

        self::assertSame([$localTime('2026-10-24 00:00'), $localTime('2026-10-25 00:00'), $localTime('2026-10-26 00:00')], $resampled->times);
        self::assertSame(25 * self::HOUR, $resampled->times[2] - $resampled->times[1]);
        self::assertSame([1.0, 3.0, 8.0], $resampled->series[0]->values);
        // the nominal length of a day
        self::assertSame(24 * self::HOUR, $sampling->stepAfterResampling($chart));
    }

    public function testHoursAreCountedFromMidnightInTheTimeZone(): void
    {
        // Kolkata is 5:30 ahead of UTC: 3-hour buckets start at 00:00, 03:00, 06:00 there, not at 05:30
        $kolkata = new \DateTimeZone('Asia/Kolkata');
        $localTime = static fn (string $time): int => (new \DateTimeImmutable($time, $kolkata))->getTimestamp();
        $times = [$localTime('2026-12-10 02:55'), $localTime('2026-12-10 03:00'), $localTime('2026-12-10 05:55'), $localTime('2026-12-10 06:05')];
        $chart = $this->chart($times, [1.0, 2.0, 4.0, 8.0]);

        $resampled = (new Sampling(SamplingIntervalEnum::ThreeHours, SamplingAggregationEnum::Maximum, $kolkata))->resample($chart);

        self::assertSame([$localTime('2026-12-10 00:00'), $localTime('2026-12-10 03:00'), $localTime('2026-12-10 06:00')], $resampled->times);
        self::assertSame([1.0, 4.0, 8.0], $resampled->series[0]->values);
    }

    public function testTheIntervalsOfTheOpenApiSchemaAreTheCasesOfTheEnum(): void
    {
        self::assertSame(SamplingIntervalEnum::values(), SamplingIntervalEnum::VALUES);
    }

    /**
     * Kolkata is 5:30 ahead of UTC, Kathmandu 5:45: buckets follow their clock, not UTC's.
     *
     * @param list<string> $buckets
     */
    #[DataProvider('zonesOffTheHour')]
    public function testBucketsShorterThanADayFollowTheClockOfTheZone(
        string $zone,
        SamplingIntervalEnum $interval,
        array $buckets,
    ): void {
        $timeZone = new \DateTimeZone($zone);
        $localTime = static fn (string $time): int => (new \DateTimeImmutable($time, $timeZone))->getTimestamp();
        $chart = $this->chart(
            [$localTime('2026-12-10 09:55'), $localTime('2026-12-10 10:00'), $localTime('2026-12-10 10:35')],
            [1.0, 2.0, 4.0],
        );

        $resampled = (new Sampling($interval, SamplingAggregationEnum::Maximum, $timeZone))->resample($chart);

        self::assertSame(array_map($localTime, $buckets), $resampled->times);
    }

    /**
     * @return iterable<string, array{string, SamplingIntervalEnum, list<string>}>
     */
    public static function zonesOffTheHour(): iterable
    {
        yield 'an hour in Kolkata' => ['Asia/Kolkata', SamplingIntervalEnum::OneHour, ['2026-12-10 09:00', '2026-12-10 10:00']];

        yield '30 minutes in Kathmandu' => [
            'Asia/Kathmandu',
            SamplingIntervalEnum::ThirtyMinutes,
            ['2026-12-10 09:30', '2026-12-10 10:00', '2026-12-10 10:30'],
        ];
    }

    public function testThreeHourBucketsFollowTheClockAcrossADaylightSavingChange(): void
    {
        // Paris moves from 02:00 to 03:00 on 28 March 2027: the 00:00 bucket only lasts two hours
        $paris = new \DateTimeZone('Europe/Paris');
        $localTime = static fn (string $time): int => (new \DateTimeImmutable($time, $paris))->getTimestamp();
        $chart = $this->chart(
            [$localTime('2027-03-28 00:30'), $localTime('2027-03-28 01:30'), $localTime('2027-03-28 03:10')],
            [1.0, 2.0, 4.0],
        );

        $resampled = (new Sampling(SamplingIntervalEnum::ThreeHours, SamplingAggregationEnum::Average, $paris))->resample($chart);

        self::assertSame([$localTime('2027-03-28 00:00'), $localTime('2027-03-28 03:00')], $resampled->times);
        self::assertSame(2 * self::HOUR, $resampled->times[1] - $resampled->times[0]);
        self::assertSame([1.5, 4.0], $resampled->series[0]->values);
    }

    public function testWeeksStartOnMondayAtMidnightInTheTimeZone(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $localTime = static fn (string $time): int => (new \DateTimeImmutable($time, $paris))->getTimestamp();
        // Sunday 6 and Monday 7 December 2026
        $chart = $this->chart([$localTime('2026-12-06 12:00'), $localTime('2026-12-06 23:00'), $localTime('2026-12-07 00:30')], [1.0, 3.0, 10.0]);

        $resampled = (new Sampling(SamplingIntervalEnum::OneWeek, SamplingAggregationEnum::Maximum, $paris))->resample($chart);

        self::assertSame([$localTime('2026-11-30 00:00'), $localTime('2026-12-07 00:00')], $resampled->times);
        self::assertSame([3.0, 10.0], $resampled->series[0]->values);
    }

    #[DataProvider('notResampled')]
    public function testAChartIsKeptAsItIsWhenItsStepsAreAlreadyAsWide(SamplingIntervalEnum $interval): void
    {
        $chart = $this->chart([self::MORNING, self::MORNING + self::HOUR, self::MORNING + 2 * self::HOUR], [1.0, null, 3.0]);
        $sampling = $this->sampling($interval);

        self::assertFalse($sampling->appliesTo($chart));
        self::assertSame($chart, $sampling->resample($chart));
        self::assertSame(self::HOUR, $sampling->stepAfterResampling($chart));
    }

    /**
     * @return iterable<string, array{SamplingIntervalEnum}>
     */
    public static function notResampled(): iterable
    {
        yield 'auto' => [SamplingIntervalEnum::Auto];

        yield 'narrower buckets' => [SamplingIntervalEnum::FiveMinutes];

        yield 'buckets as wide' => [SamplingIntervalEnum::OneHour];
    }

    public function testAChartOfOnePointHasNoStep(): void
    {
        $chart = $this->chart([self::MORNING, self::MORNING + 300], [1.0, 2.0]);

        self::assertNull($this->sampling(SamplingIntervalEnum::OneDay)->stepAfterResampling($chart));
        self::assertNull(Sampling::none()->stepAfterResampling($this->chart([self::MORNING], [1.0])));
    }

    private function sampling(SamplingIntervalEnum $interval): Sampling
    {
        return new Sampling($interval, SamplingAggregationEnum::Average, new \DateTimeZone('UTC'));
    }

    /**
     * @param list<int> $times
     * @param list<float|null> $values
     */
    private function chart(array $times, array $values): MetricChart
    {
        return new MetricChart(MetricChart::DEFAULT_BASE, $times, [
            new MetricSeries(
                metric: new GraphMetric(1, 'rta', 'ms', new GraphService(1, 1, 'host', 1, 'ping')),
                style: new CurveStyle(null, null, false, false, false, null, 80, null),
                values: $values,
                minimum: 1.0,
                maximum: 9.0,
                average: 5.0,
                last: 9.0,
                warningHigh: null,
                warningLow: null,
                criticalHigh: null,
                criticalLow: null,
            ),
        ]);
    }
}
