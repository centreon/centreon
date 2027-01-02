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

namespace App\PlatformStatus\Domain\Model\Databases;

enum PartitioningStateEnum: string
{
    case UpToDate = 'up_to_date';

    /** The next days have a partition, though fewer than they should: the daily task missed at least a day, or the setting has just been raised. */
    case Late = 'late';

    /** No partition is left for today: everything new piles up in the last one. */
    case Stopped = 'stopped';

    case NotPartitioned = 'not_partitioned';
}
