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

/**
 * The archived days a reporting period accounts for: the days the archive holds wholly within the period, and among
 * them only the reporting days, by the time each archived day starts.
 */
final readonly class ArchiveWindow
{
    /**
     * @param Collection<TimeRange> $reportingDays the reporting days of the period, as ranges of consecutive days
     */
    public function __construct(
        public int $start,
        public int $end,
        public Collection $reportingDays,
    ) {
    }

    /**
     * Whether the period holds no reporting day: nothing archived counts.
     */
    public function isEmpty(): bool
    {
        return \count($this->reportingDays) === 0;
    }
}
