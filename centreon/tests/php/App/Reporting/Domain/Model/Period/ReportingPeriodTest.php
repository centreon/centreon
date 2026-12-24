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

use App\Reporting\Domain\Exception\InvalidReportingPeriodException;
use App\Reporting\Domain\Model\Period\PeriodPresetEnum;
use App\Reporting\Domain\Model\Period\ReportingPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportingPeriodTest extends TestCase
{
    /**
     * @return iterable<string, array{string, PeriodPresetEnum, string, string}>
     */
    public static function providePresets(): iterable
    {
        // a Wednesday
        $now = '2026-12-16 10:30:00';

        yield 'yesterday' => [$now, PeriodPresetEnum::Yesterday, '2026-12-15', '2026-12-16'];

        yield 'this week, from its Monday' => [$now, PeriodPresetEnum::ThisWeek, '2026-12-14', '2026-12-16'];

        yield 'the last 7 days' => [$now, PeriodPresetEnum::Last7Days, '2026-12-09', '2026-12-16'];

        yield 'this month' => [$now, PeriodPresetEnum::ThisMonth, '2026-12-01', '2026-12-16'];

        yield 'the last 30 days' => [$now, PeriodPresetEnum::Last30Days, '2026-11-16', '2026-12-16'];

        yield 'last month' => [$now, PeriodPresetEnum::LastMonth, '2026-11-01', '2026-12-01'];

        yield 'this year' => [$now, PeriodPresetEnum::ThisYear, '2026-01-01', '2026-12-16'];

        yield 'last year' => [$now, PeriodPresetEnum::LastYear, '2025-01-01', '2026-01-01'];

        // to date, a period is never empty: it starts with the week, month or year of yesterday
        yield 'this week, on a Monday' => ['2026-12-14 00:00:00', PeriodPresetEnum::ThisWeek, '2026-12-07', '2026-12-14'];

        yield 'this month, on its first day' => ['2027-01-01 08:00:00', PeriodPresetEnum::ThisMonth, '2026-12-01', '2027-01-01'];

        yield 'this year, on its first day' => ['2027-01-01 08:00:00', PeriodPresetEnum::ThisYear, '2026-01-01', '2027-01-01'];

        yield 'last month, in March' => ['2028-03-31 23:59:59', PeriodPresetEnum::LastMonth, '2028-02-01', '2028-03-01'];
    }

    #[DataProvider('providePresets')]
    public function testAPresetEndsAtTheStartOfToday(string $now, PeriodPresetEnum $preset, string $start, string $end): void
    {
        $timezone = new \DateTimeZone('Europe/Paris');

        $period = ReportingPeriod::fromPreset($preset, new \DateTimeImmutable($now, $timezone));

        self::assertSame("{$start}T00:00:00", $period->start->format('Y-m-d\TH:i:s'));
        self::assertSame("{$end}T00:00:00", $period->end->format('Y-m-d\TH:i:s'));
        self::assertSame('Europe/Paris', $period->timezone()->getName());
        self::assertSame($preset, $period->preset);
    }

    public function testDaysRunFromTheStartOfTheFirstOneToTheEndOfTheLastOne(): void
    {
        $timezone = new \DateTimeZone('Europe/Paris');

        $period = ReportingPeriod::fromDays(
            new \DateTimeImmutable('2026-10-24 15:00', $timezone),
            new \DateTimeImmutable('2026-10-26', $timezone),
            new \DateTimeImmutable('2026-12-16 10:30', $timezone),
        );

        // the day daylight saving time ends lasts 25 hours: still 3 days
        self::assertSame('2026-10-24T00:00:00+02:00', $period->start->format(\DATE_ATOM));
        self::assertSame('2026-10-27T00:00:00+01:00', $period->end->format(\DATE_ATOM));
        self::assertSame(3, $period->dayCount());
        self::assertNull($period->preset);
    }

    public function testASingleDayIsAPeriod(): void
    {
        $now = new \DateTimeImmutable('2026-12-16 10:30');

        self::assertSame(1, ReportingPeriod::fromDays(new \DateTimeImmutable('2026-12-15'), new \DateTimeImmutable('2026-12-15'), $now)->dayCount());
    }

    public function testItRefusesAPeriodEndingBeforeItStarts(): void
    {
        $this->expectExceptionObject(InvalidReportingPeriodException::endsBeforeItStarts());

        ReportingPeriod::fromDays(new \DateTimeImmutable('2026-12-10'), new \DateTimeImmutable('2026-12-09'), new \DateTimeImmutable('2026-12-16'));
    }

    public function testItRefusesTodayWhichIsNotArchivedYet(): void
    {
        $this->expectExceptionObject(InvalidReportingPeriodException::endsAfterYesterday());

        ReportingPeriod::fromDays(new \DateTimeImmutable('2026-12-10'), new \DateTimeImmutable('2026-12-16'), new \DateTimeImmutable('2026-12-16 23:59'));
    }

    public function testItAcceptsALeapYear(): void
    {
        $period = ReportingPeriod::fromDays(new \DateTimeImmutable('2028-01-01'), new \DateTimeImmutable('2028-12-31'), new \DateTimeImmutable('2029-01-01'));

        self::assertSame(ReportingPeriod::MAX_DAYS, $period->dayCount());
    }

    public function testItRefusesAPeriodLongerThanALeapYear(): void
    {
        $this->expectExceptionObject(InvalidReportingPeriodException::tooLong(ReportingPeriod::MAX_DAYS));

        ReportingPeriod::fromDays(new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2026-01-02'), new \DateTimeImmutable('2026-12-16'));
    }
}
