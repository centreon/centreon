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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\Resource\PollerPerformance;

use ApiPlatform\Metadata\ApiProperty;
use App\PlatformStatus\Domain\Model\BrokerStatistics\StatisticsFailureEnum;
use App\PlatformStatus\Domain\Model\PollerPerformance\MapNodeKindEnum;

final readonly class MapNodeOutput
{
    public function __construct(
        #[ApiProperty(identifier: false)]
        public string $id,
        #[ApiProperty(description: '`engine`: the broker module of an engine. `server`: a server that is not a poller of the user')]
        public MapNodeKindEnum $kind,
        public string $name,
        #[ApiProperty(description: 'The poller of an engine or a broker')]
        public ?int $pollerId,
        #[ApiProperty(description: 'Why its statistics do not tell the state of its links, null when they are there. `not_enabled`: its configuration turns them off')]
        public ?StatisticsFailureEnum $failure,
        #[ApiProperty(description: 'Whether its statistics are too old to tell the state of its links')]
        public bool $isOutdated,
    ) {
    }
}
