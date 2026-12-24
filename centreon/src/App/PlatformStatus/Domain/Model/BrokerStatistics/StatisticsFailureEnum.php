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

namespace App\PlatformStatus\Domain\Model\BrokerStatistics;

/**
 * Why the statistics of a broker cannot be shown.
 */
enum StatisticsFailureEnum: string
{
    /** Its configuration turns them off. */
    case NotEnabled = 'not_enabled';

    /** The broker of this server does not answer: it is most likely stopped. */
    case NotPublished = 'not_published';

    /** Nothing was brought back from the poller yet. */
    case NotCollected = 'not_collected';

    /** Something is there, which is not what a broker publishes, or is out of reach. */
    case Unreadable = 'unreadable';
}
