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

namespace Tests\App\Reporting\Domain\Model\Period;

use App\Reporting\Domain\Model\Period\ReportingPeriod;
use App\Reporting\Domain\Model\Period\ReportingTimeSettings;
use App\Reporting\Domain\Model\Period\TimeRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportingTimeSettingsTest extends TestCase
{
    private const DAY = 86_400;
    private const EVERY_DAY = [1, 2, 3, 4, 5, 6, 7];
    private const WEEKDAYS = [1, 2, 3, 4, 5];

    public function testEveryDayAllDayCountsTheWholePeriod(): void
    {
        $duration = (new ReportingTimeSettings(self::EVERY_DAY, 0, self::DAY))->durationOf($this->twoWeeks('UTC'));

        self::assertSame(14 * self::DAY, $duration->reported);
        self::assertSame(14 * self::DAY, $duration->total);
    }

    public function testOnlyTheReportingHoursOfTheReportingDaysAreReported(): void
    {
        // 8:30 to 18:00, from Monday to Friday
        $duration = (new ReportingTimeSettings(self::WEEKDAYS, 30_600, 64_800))->durationOf($this->twoWeeks('UTC'));

        self::assertSame(10 * 34_200, $duration->reported);
        self::assertSame(14 * 34_200, $duration->total);
    }

    public function testNoReportingDayReportsNothing(): void
    {
        $duration = (new ReportingTimeSettings([], 0, self::DAY))->durationOf($this->twoWeeks('UTC'));

        self::assertSame(0, $duration->reported);
        self::assertSame(14 * self::DAY, $duration->total);
    }

    public function testHoursEndingBeforeTheyStartCountNothing(): void
    {
        $settings = new ReportingTimeSettings(self::EVERY_DAY, 64_800, 30_600);

        self::assertSame(0, $settings->durationOf($this->twoWeeks('UTC'))->total);
    }

    /**
     * @return iterable<string, array{string, string, list<int>, int, int, int, int}>
     */
    public static function provideDaylightSavingTimeChanges(): iterable
    {
        // 2026-10-25, a Sunday, lasts 25 hours in Paris
        yield 'autumn, whole days' => ['2026-10-24', '2026-10-26', self::EVERY_DAY, 0, self::DAY, 73 * 3_600, 73 * 3_600];

        yield 'autumn, the days after the change keep their day of the week' => ['2026-10-24', '2026-10-30', self::WEEKDAYS, 0, self::DAY, 5 * self::DAY, 7 * self::DAY + 3_600];

        yield 'autumn, the hours of the change' => ['2026-10-25', '2026-10-25', self::EVERY_DAY, 0, 6 * 3_600, 7 * 3_600, 7 * 3_600];

        yield 'autumn, hours away from the change' => ['2026-10-25', '2026-10-25', self::EVERY_DAY, 8 * 3_600, 18 * 3_600, 10 * 3_600, 10 * 3_600];

        // 2026-03-29, a Sunday, lasts 23 hours in Paris
        yield 'spring, whole days' => ['2026-03-28', '2026-03-30', self::EVERY_DAY, 0, self::DAY, 71 * 3_600, 71 * 3_600];

        yield 'spring, the days after the change keep their day of the week' => ['2026-03-28', '2026-04-03', self::WEEKDAYS, 0, self::DAY, 5 * self::DAY, 7 * self::DAY - 3_600];

        yield 'spring, hours away from the change' => ['2026-03-29', '2026-03-29', self::EVERY_DAY, 8 * 3_600, 18 * 3_600, 10 * 3_600, 10 * 3_600];
    }

    /**
     * @param list<int> $weekdays
     */
    #[DataProvider('provideDaylightSavingTimeChanges')]
    public function testTheDaysAreThoseOfTheCalendarWhenTheClockChanges(
        string $first,
        string $last,
        array $weekdays,
        int $dayStart,
        int $dayEnd,
        int $reported,
        int $total,
    ): void {
        $timezone = new \DateTimeZone('Europe/Paris');
        $period = ReportingPeriod::fromDays(
            new \DateTimeImmutable($first, $timezone),
            new \DateTimeImmutable($last, $timezone),
            new \DateTimeImmutable('2026-12-16', $timezone),
        );

        $duration = (new ReportingTimeSettings($weekdays, $dayStart, $dayEnd))->durationOf($period);

        self::assertSame($reported, $duration->reported);
        self::assertSame($total, $duration->total);
    }

    public function testTheArchiveWindowHoldsTheReportingDaysAsRangesOfConsecutiveDays(): void
    {
        $period = $this->twoWeeks('UTC');

        $window = (new ReportingTimeSettings(self::WEEKDAYS, 0, self::DAY))->archiveWindowOf($period);

        $monday = $period->start->getTimestamp();
        self::assertSame($monday, $window->start);
        self::assertSame($monday + 14 * self::DAY, $window->end);
        self::assertEquals(
            [
                new TimeRange($monday, $monday + 5 * self::DAY),
                new TimeRange($monday + 7 * self::DAY, $monday + 12 * self::DAY),
            ],
            $window->reportingDays->toArray(),
        );
        self::assertFalse($window->isEmpty());
    }

    public function testEveryDayMakesASingleRange(): void
    {
        $period = $this->twoWeeks('UTC');

        $window = (new ReportingTimeSettings(self::EVERY_DAY, 0, self::DAY))->archiveWindowOf($period);

        self::assertEquals([new TimeRange($window->start, $window->end)], $window->reportingDays->toArray());
    }

    public function testTheArchiveWindowFollowsTheCalendarDaysOfTheTimeZone(): void
    {
        $timezone = new \DateTimeZone('Europe/Paris');
        $period = ReportingPeriod::fromDays(
            new \DateTimeImmutable('2026-10-24', $timezone),
            new \DateTimeImmutable('2026-10-27', $timezone),
            new \DateTimeImmutable('2026-12-16', $timezone),
        );

        $window = (new ReportingTimeSettings([1, 2], 0, self::DAY))->archiveWindowOf($period);

        self::assertEquals(
            [new TimeRange(
                (new \DateTimeImmutable('2026-10-26', $timezone))->getTimestamp(),
                (new \DateTimeImmutable('2026-10-28', $timezone))->getTimestamp(),
            )],
            $window->reportingDays->toArray(),
        );
    }

    public function testNoReportingDayMakesAnEmptyWindow(): void
    {
        self::assertTrue((new ReportingTimeSettings([6, 7], 0, self::DAY))->archiveWindowOf(
            ReportingPeriod::fromDays(new \DateTimeImmutable('2026-12-14'), new \DateTimeImmutable('2026-12-18'), new \DateTimeImmutable('2026-12-20')),
        )->isEmpty());
    }

    public function testItSortsTheWeekdaysOnce(): void
    {
        self::assertSame([1, 3, 7], (new ReportingTimeSettings([7, 1, 3, 1], 0, self::DAY))->weekdays());
    }

    public function testItRefusesADayOfTheWeekOutOfRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ReportingTimeSettings([0], 0, self::DAY);
    }

    public function testItRefusesHoursOutOfTheDay(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ReportingTimeSettings(self::EVERY_DAY, 0, self::DAY + 1);
    }

    /**
     * From a Monday to the Sunday of the next week.
     */
    private function twoWeeks(string $timezone): ReportingPeriod
    {
        $zone = new \DateTimeZone($timezone);

        return ReportingPeriod::fromDays(
            new \DateTimeImmutable('2026-11-02', $zone),
            new \DateTimeImmutable('2026-11-15', $zone),
            new \DateTimeImmutable('2026-12-16', $zone),
        );
    }
}
