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
 * A state a monitored resource spends time in over a reporting period, as the reporting cron archives it.
 */
enum AvailabilityStatusEnum: string
{
    case Up = 'up';
    case Down = 'down';
    case Unreachable = 'unreachable';
    case Ok = 'ok';
    case Warning = 'warning';
    case Critical = 'critical';
    case Unknown = 'unknown';

    /** In a scheduled downtime, whatever the state. */
    case Downtime = 'downtime';

    /** No state known: not monitored, no data archived, or outside the archive. */
    case Undetermined = 'undetermined';

    /**
     * Whether the state was checked outside a downtime: the known time, the legacy "mean time", is spent in these
     * states only, and only they raise alerts.
     */
    public function isKnown(): bool
    {
        return $this !== self::Downtime && $this !== self::Undetermined;
    }
}
