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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration;

use ApiPlatform\Metadata\ApiProperty;

final readonly class CentreonAgentConfigurationOutput
{
    /**
     * @param list<AgentTokenOutput> $tokens
     * @param list<AgentHostOutput> $hosts
     */
    public function __construct(
        public bool $agentInitiated,
        public bool $pollerInitiated,
        public ?int $port,
        public ?string $otelPublicCertificate,
        public ?string $otelCaCertificate,
        public ?string $otelPrivateKey,
        public array $tokens,
        public bool $createHostAuto,
        public array $hosts,

        #[ApiProperty(description: 'How many other hosts the configuration has, which the user cannot access. An update keeps them.')]
        public int $hiddenHostsCount,
    ) {
    }
}
