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

namespace App\Reporting\Domain\Model\Availability;

use Webmozart\Assert\Assert;

/**
 * What the archive holds for one day: of a resource, or of the average member of a group archived that day.
 */
final readonly class DailyArchive
{
    /**
     * @param int $start when the day starts, as a Unix timestamp
     * @param int $end when the day ends, as a Unix timestamp
     */
    public function __construct(
        public int $start,
        public int $end,
        public ArchiveTotals $archive,
    ) {
        Assert::lessThan($start, $end);
    }

    /**
     * The calendar day of the time zone that holds the middle of the archived one: the same, unless the cron archives
     * the days of another time zone.
     */
    public function dayIn(\DateTimeZone $timezone): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@' . intdiv($this->start + $this->end, 2)))->setTimezone($timezone)->setTime(0, 0);
    }
}
