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
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerDirectionEnum;

final readonly class BrokerEndpointOutput
{
    /**
     * @param list<BrokerConnectionOutput> $clients
     * @param list<string> $peers
     */
    public function __construct(
        #[ApiProperty(description: 'Null when the endpoint is not in the configuration of the broker')]
        public ?BrokerDirectionEnum $direction,
        public BrokerConnectionOutput $connection,
        #[ApiProperty(description: 'Null for an endpoint that does not listen')]
        public ?bool $isOnePeerRetention,
        #[ApiProperty(description: 'What takes over when the connection fails')]
        public ?BrokerConnectionOutput $failover,
        #[ApiProperty(description: 'A connection for each peer that joined an endpoint that listens')]
        public array $clients,
        #[ApiProperty(description: 'The addresses of these peers. The broker does not tell which connection each one uses')]
        public array $peers,
    ) {
    }
}
