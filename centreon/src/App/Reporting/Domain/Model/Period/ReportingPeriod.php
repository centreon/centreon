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

use App\Reporting\Domain\Exception\InvalidReportingPeriodException;
use Webmozart\Assert\Assert;

/**
 * Whole days to report on, from the start of the first one to the start of the day after the last one, in the time
 * zone the reporting cron cuts the archive into days.
 */
final readonly class ReportingPeriod
{
    /** The longest period, a leap year: the longest predefined period. */
    public const MAX_DAYS = 366;

    private function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
        public ?PeriodPresetEnum $preset,
    ) {
        Assert::same($start->getTimezone()->getName(), $end->getTimezone()->getName());
        Assert::lessThan($start, $end);
    }

    /**
     * @param \DateTimeImmutable $now in the reporting time zone
     */
    public static function fromPreset(PeriodPresetEnum $preset, \DateTimeImmutable $now): self
    {
        $today = $now->setTime(0, 0);
        $yesterday = $today->modify('-1 day');

        [$start, $end] = match ($preset) {
            PeriodPresetEnum::Yesterday => [$yesterday, $today],
            PeriodPresetEnum::ThisWeek => [$yesterday->modify('-' . ((int) $yesterday->format('N') - 1) . ' days'), $today],
            PeriodPresetEnum::Last7Days => [$today->modify('-7 days'), $today],
            PeriodPresetEnum::ThisMonth => [$yesterday->modify('first day of this month'), $today],
            PeriodPresetEnum::Last30Days => [$today->modify('-30 days'), $today],
            PeriodPresetEnum::LastMonth => [$today->modify('first day of last month'), $today->modify('first day of this month')],
            PeriodPresetEnum::ThisYear => [$yesterday->setDate((int) $yesterday->format('Y'), 1, 1), $today],
            PeriodPresetEnum::LastYear => [
                $today->setDate((int) $today->format('Y') - 1, 1, 1),
                $today->setDate((int) $today->format('Y'), 1, 1),
            ],
        };

        return new self($start, $end, $preset);
    }

    /**
     * From the first to the last day, both included.
     *
     * @param \DateTimeImmutable $firstDay any time of the day, in the reporting time zone
     * @param \DateTimeImmutable $lastDay any time of the day, in the reporting time zone
     * @param \DateTimeImmutable $now in the reporting time zone
     *
     * @throws InvalidReportingPeriodException
     */
    public static function fromDays(\DateTimeImmutable $firstDay, \DateTimeImmutable $lastDay, \DateTimeImmutable $now): self
    {
        $start = $firstDay->setTime(0, 0);
        $end = $lastDay->setTime(0, 0)->modify('+1 day');

        if ($start >= $end) {
            throw InvalidReportingPeriodException::endsBeforeItStarts();
        }
        if ($end > $now->setTime(0, 0)) {
            throw InvalidReportingPeriodException::endsAfterYesterday();
        }

        $period = new self($start, $end, null);
        if ($period->dayCount() > self::MAX_DAYS) {
            throw InvalidReportingPeriodException::tooLong(self::MAX_DAYS);
        }

        return $period;
    }

    public function timezone(): \DateTimeZone
    {
        return $this->start->getTimezone();
    }

    /**
     * The number of calendar days, whatever the daylight saving time changes.
     */
    public function dayCount(): int
    {
        $days = $this->start->diff($this->end)->days;
        Assert::integer($days);

        return $days;
    }
}
