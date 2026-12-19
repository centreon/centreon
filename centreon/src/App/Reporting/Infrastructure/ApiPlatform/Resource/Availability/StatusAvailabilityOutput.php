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
 * The time spent in one status over the period.
 */
final readonly class StatusAvailabilityOutput
{
    /**
     * @param string $status up, down, unreachable for a host; ok, warning, critical, unknown for a service; downtime
     *                       and undetermined for both
     * @param int $duration in seconds; for a group, the average of its members, rounded
     * @param float $percentage the share of the period, rounded to 2 decimals
     * @param ?float $percentageOfKnownTime the share of the time spent in a known status, outside downtimes, rounded to
     *                                      2 decimals; null for downtime and undetermined
     * @param ?int $alerts the alerts raised in the status; null for downtime and undetermined
     */
    public function __construct(
        #[ApiProperty(openapiContext: ['enum' => ['up', 'down', 'unreachable', 'ok', 'warning', 'critical', 'unknown', 'downtime', 'undetermined']])]
        public string $status,
        public int $duration,
        public float $percentage,
        public ?float $percentageOfKnownTime,
        public ?int $alerts,
    ) {
    }
}
