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

namespace App\PlatformStatus\Domain\Model\EngineStatistics;

enum EngineMetricEnum: string
{
    case Minimum = 'min';
    case Maximum = 'max';
    case Average = 'average';
    case LastMinute = 'last_minute';
    case Last5Minutes = 'last_5_minutes';
    case Last15Minutes = 'last_15_minutes';
    case LastHour = 'last_hour';
    case Up = 'up';
    case Down = 'down';
    case Unreachable = 'unreachable';
    case Ok = 'ok';
    case Warning = 'warning';
    case Critical = 'critical';
    case Unknown = 'unknown';
    case InUse = 'in_use';
    case MaximumUsed = 'max_used';
    case TotalAvailable = 'total_available';
}
