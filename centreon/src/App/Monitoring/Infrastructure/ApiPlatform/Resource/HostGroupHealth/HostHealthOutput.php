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

namespace App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth;

use ApiPlatform\Metadata\ApiProperty;
use App\Monitoring\Domain\Model\HostGroupHealth\HostColorEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostStatusEnum;

final readonly class HostHealthOutput
{
    /**
     * @param list<ServiceProblemOutput> $problems
     */
    public function __construct(
        public int $id,
        public string $name,
        public HostStatusEnum $status,
        public bool $isAcknowledged,
        public bool $isInDowntime,
        #[ApiProperty(genId: false)]
        public ServiceCountsOutput $services,
        #[ApiProperty(
            description: 'The first services in problem, the most severe first, at most ' . HostHealth::MAX_LISTED_PROBLEMS . '; the service counts cover them all.',
            genId: false,
        )]
        public array $problems,
        #[ApiProperty(description: 'The colour of the host, as the description of the operation defines it')]
        public HostColorEnum $color,
        #[ApiProperty(description: 'Whether the host itself is down or unreachable, and that problem counts in its colour')]
        public bool $isHostDown,
        #[ApiProperty(description: 'How many services of the host count in its colour')]
        public int $affectedServices,
        #[ApiProperty(description: 'Whether the poller of the host is running; when it is not, the statuses may be out of date')]
        public bool $isPollerRunning,
    ) {
    }
}
