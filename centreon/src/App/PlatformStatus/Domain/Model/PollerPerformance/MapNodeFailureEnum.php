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

namespace App\PlatformStatus\Domain\Model\PollerPerformance;

use App\PlatformStatus\Domain\Model\BrokerStatistics\StatisticsFailureEnum;

/**
 * Why the statistics of a broker of the map are not there.
 */
enum MapNodeFailureEnum: string
{
    case NotPublished = 'not_published';
    case NotCollected = 'not_collected';
    case Unreadable = 'unreadable';

    /** Its configuration turns them off: Broker Statistics leaves it out. */
    case NotEnabled = 'not_enabled';

    public static function ofStatistics(StatisticsFailureEnum $failure): self
    {
        return match ($failure) {
            StatisticsFailureEnum::NotPublished => self::NotPublished,
            StatisticsFailureEnum::NotCollected => self::NotCollected,
            StatisticsFailureEnum::Unreadable => self::Unreadable,
        };
    }
}
