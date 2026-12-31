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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\Resource\BrokerStatistics;

use ApiPlatform\Metadata\ApiProperty;
use App\PlatformStatus\Domain\Model\BrokerStatistics\StatisticsFailureEnum;

final readonly class BrokerOutput
{
    /**
     * @param list<BrokerEndpointOutput> $endpoints
     * @param list<BrokerModuleOutput> $modules
     */
    public function __construct(
        public string $name,
        #[ApiProperty(description: 'Null when the statistics are there. `not_published`: the broker of this server does not answer. `not_collected`: nothing was brought back from the poller. `unreadable`: the content is not valid, or out of reach')]
        public ?StatisticsFailureEnum $failure,
        public ?string $version = null,
        public ?\DateTimeImmutable $measuredAt = null,
        #[ApiProperty(description: 'Whether the statistics are too old to tell what the broker does now')]
        public bool $isOutdated = false,
        public array $endpoints = [],
        public array $modules = [],
    ) {
    }
}
