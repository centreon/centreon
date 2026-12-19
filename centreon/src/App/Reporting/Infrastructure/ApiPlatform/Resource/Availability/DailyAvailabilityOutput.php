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

use ApiPlatform\Metadata\ApiProperty;

/**
 * The availability of one day, as archived: its percentages are shares of the time the archive holds for it.
 */
final readonly class DailyAvailabilityOutput
{
    /**
     * @param string $date the day, `YYYY-MM-DD`, in the time zone of the period
     * @param \DateTimeImmutable $start when the day starts
     * @param \DateTimeImmutable $end when the day ends
     * @param list<StatusAvailabilityOutput> $statuses the statuses of a host, or of a service
     */
    public function __construct(
        public string $date,
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
        #[ApiProperty(genId: false)]
        public array $statuses,
        public int $totalAlerts,
    ) {
    }
}
