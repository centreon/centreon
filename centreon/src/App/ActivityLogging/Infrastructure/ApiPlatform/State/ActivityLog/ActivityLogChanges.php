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

namespace App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\FieldChange;
use App\Shared\Domain\Collection;

/**
 * A log with what its changes view shows beyond the log itself: the fields it changed and the URL of its target's
 * configuration page (none when the target has no page).
 */
final readonly class ActivityLogChanges
{
    /**
     * @param Collection<FieldChange> $changes
     */
    public function __construct(
        public ActivityLog $log,
        public Collection $changes,
        public ?string $configurationUrl = null,
    ) {
    }
}
