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

namespace App\Monitoring\Domain\Model\Downtime;

/**
 * Where a downtime stands, as {@see Downtime::statusAt()} tells. Every downtime is in exactly one of them.
 */
enum DowntimeStatusEnum: string
{
    /** Its window is still ahead, or open and not yet entered by a flexible downtime. */
    case Scheduled = 'scheduled';

    /**
     * It has started and not ended: the resource's alerts and notifications are suspended. Unless its window ended
     * more than Downtime::STALE_AFTER ago: the end was never reported, it is finished.
     */
    case InProgress = 'in_progress';

    /** It ended by itself, or its window closed before it ever started. */
    case Finished = 'finished';

    /** Someone cancelled it. */
    case Cancelled = 'cancelled';

    /**
     * Whether a downtime in this status still matters to the engine, and may be cancelled.
     */
    public function isActive(): bool
    {
        return $this === self::Scheduled || $this === self::InProgress;
    }
}
