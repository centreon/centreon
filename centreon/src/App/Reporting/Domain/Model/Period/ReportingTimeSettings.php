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

namespace App\Reporting\Domain\Model\Period;

use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

/**
 * Which time a report counts, from the `report_*` parameters of the platform: the days of the week reported on, and
 * the hours of each day. The reporting cron already archives the reporting hours only; a report counts the
 * reporting days only.
 */
final readonly class ReportingTimeSettings
{
    private const SECONDS_PER_DAY = 86_400;

    /** @var list<int<1, 7>> */
    private array $weekdays;

    /**
     * @param list<int> $weekdays the reporting days of the week, ISO-8601 numbered: 1 for Monday to 7 for Sunday
     * @param int $dayStart when the reporting hours start, in seconds after midnight
     * @param int $dayEnd when the reporting hours end, in seconds after midnight, 86400 for midnight
     */
    public function __construct(
        array $weekdays,
        public int $dayStart,
        public int $dayEnd,
    ) {
        $validWeekdays = [];
        foreach ($weekdays as $weekday) {
            Assert::range($weekday, 1, 7, 'A day of the week is numbered from %2$s to %3$s, got %s.');
            $validWeekdays[] = $weekday;
        }
        sort($validWeekdays);
        $this->weekdays = array_values(array_unique($validWeekdays));
        Assert::range($dayStart, 0, self::SECONDS_PER_DAY);
        Assert::range($dayEnd, 0, self::SECONDS_PER_DAY);
    }

    /**
     * @return list<int<1, 7>>
     */
    public function weekdays(): array
    {
        return $this->weekdays;
    }

    /**
     * How long the period lasts, counting the reporting hours of each of its calendar days as the reporting cron
     * archives them: a day the daylight saving time changes lasts 23 or 25 hours, less the hours not reported.
     */
    public function durationOf(ReportingPeriod $period): ReportingDuration
    {
        $reported = 0;
        $total = 0;
        foreach ($this->daysOf($period) as $day) {
            $length = $this->reportingTimeOf($day);
            $total += $length;
            if ($this->isReportingDay($day)) {
                $reported += $length;
            }
        }

        return new ReportingDuration($reported, $total);
    }

    /**
     * The archived days the period accounts for: its reporting days, as calendar days of its time zone.
     */
    public function archiveWindowOf(ReportingPeriod $period): ArchiveWindow
    {
        /** @var list<TimeRange> $ranges */
        $ranges = [];
        $from = null;
        foreach ($this->daysOf($period) as $day) {
            if (! $this->isReportingDay($day)) {
                if ($from !== null) {
                    $ranges[] = new TimeRange($from, $day->getTimestamp());
                    $from = null;
                }

                continue;
            }
            $from ??= $day->getTimestamp();
        }
        if ($from !== null) {
            $ranges[] = new TimeRange($from, $period->end->getTimestamp());
        }

        return new ArchiveWindow(
            $period->start->getTimestamp(),
            $period->end->getTimestamp(),
            new Collection($ranges, TimeRange::class),
        );
    }

    public function isReportingDay(\DateTimeImmutable $day): bool
    {
        return \in_array((int) $day->format('N'), $this->weekdays, true);
    }

    /**
     * The start of each calendar day of the period, in its time zone.
     *
     * @return list<\DateTimeImmutable>
     */
    private function daysOf(ReportingPeriod $period): array
    {
        $days = [];
        for ($day = $period->start; $day < $period->end; $day = $day->modify('+1 day')) {
            $days[] = $day;
        }

        return $days;
    }

    /**
     * The seconds between the start and the end of the reporting hours of a day, on the clock of its time zone; none
     * when they end before they start.
     */
    private function reportingTimeOf(\DateTimeImmutable $day): int
    {
        $start = $day->setTime(0, 0, $this->dayStart)->getTimestamp();
        $end = $day->setTime(0, 0, $this->dayEnd)->getTimestamp();

        return max(0, $end - $start);
    }
}
