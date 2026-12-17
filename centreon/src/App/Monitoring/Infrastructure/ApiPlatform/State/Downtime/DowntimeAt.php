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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\Downtime;

use App\Monitoring\Domain\Model\Downtime\Downtime;

/**
 * A downtime as read at a given time: its status changes with time alone, and every downtime of a response is
 * shown at the time the request read them.
 */
final readonly class DowntimeAt
{
    public function __construct(
        public Downtime $downtime,
        public \DateTimeImmutable $readAt,
    ) {
    }
}
