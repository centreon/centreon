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

use App\Shared\Domain\Collection;

final readonly class BrokerStatistics
{
    /** Gorgone brings them back every five minutes: three times missed. */
    private const MAXIMUM_AGE_IN_SECONDS = 900;

    /**
     * @param Collection<BrokerEndpoint> $endpoints
     * @param Collection<BrokerModule> $modules
     */
    public function __construct(
        public ?string $version,
        public \DateTimeImmutable $measuredAt,
        public Collection $endpoints,
        public Collection $modules,
    ) {
    }

    /**
     * Whether they tell the past rather than what the broker does now.
     */
    public function isOutdated(\DateTimeImmutable $now): bool
    {
        return $now->getTimestamp() - $this->measuredAt->getTimestamp() > self::MAXIMUM_AGE_IN_SECONDS;
    }
}
