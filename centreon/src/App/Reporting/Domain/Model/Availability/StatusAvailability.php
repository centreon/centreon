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

/**
 * The time a resource spent in one status over a period.
 */
final readonly class StatusAvailability
{
    /**
     * @param float $duration in seconds; an average for a group
     * @param float $percentage share of the whole period, rounded to 2 decimals
     * @param ?float $percentageOfKnownTime share of the time spent in a known status (the legacy "mean time"),
     *                                      rounded to 2 decimals; null for the downtime and undetermined statuses
     * @param ?int $alerts the alerts raised in the status; null for the downtime and undetermined statuses
     */
    public function __construct(
        public AvailabilityStatusEnum $status,
        public float $duration,
        public float $percentage,
        public ?float $percentageOfKnownTime,
        public ?int $alerts,
    ) {
    }
}
