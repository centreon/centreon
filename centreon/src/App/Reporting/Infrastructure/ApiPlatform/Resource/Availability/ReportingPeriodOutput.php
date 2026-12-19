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

namespace App\Reporting\Infrastructure\ApiPlatform\Resource\Availability;

/**
 * The whole days reported on.
 */
final readonly class ReportingPeriodOutput
{
    /**
     * @param \DateTimeImmutable $start the start of the first day
     * @param \DateTimeImmutable $end the start of the day after the last one
     * @param string $timezone the time zone the days are counted in: the one the reporting cron archives them in
     * @param ?string $preset the predefined period asked for, if any
     * @param int $reportedDuration the time counted, in seconds: the reporting hours of the reporting days
     */
    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
        public string $timezone,
        public ?string $preset,
        public int $reportedDuration,
    ) {
    }
}
