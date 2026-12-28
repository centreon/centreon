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
use App\MonitoringConfiguration\Infrastructure\Validator\CertificateFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A certificate path without a leading slash is relative to /etc/pki/. What an agent connecting to the poller needs is
 * dropped unless `agentInitiated`, and the hosts unless `pollerInitiated`.
 */
#[Assert\Expression('this.agentInitiated or this.pollerInitiated', message: 'At least one connection mode must be enabled.')]
final readonly class CentreonAgentConfigurationInput
{
    /**
     * @param list<AgentTokenInput> $tokens
     * @param list<AgentHostInput> $hosts
     */
    public function __construct(
        #[ApiProperty(description: 'The agent connects to the poller.')]
        public bool $agentInitiated = false,

        #[ApiProperty(description: 'The poller connects to the agent.')]
        public bool $pollerInitiated = false,

        #[ApiProperty(description: 'Mandatory when the agent connects to the poller.')]
        #[Assert\When(expression: 'this.agentInitiated', constraints: [new Assert\NotNull()])]
        #[Assert\Range(min: 1, max: 65535)]
        public ?int $port = null,

        #[CertificateFile]
        public ?string $otelPublicCertificate = null,

        #[CertificateFile]
        public ?string $otelCaCertificate = null,

        #[CertificateFile(CertificateFile::PRIVATE_KEY_EXTENSIONS)]
        public ?string $otelPrivateKey = null,

        #[ApiProperty(description: 'Mandatory when the agent connects to the poller.')]
        #[Assert\When(expression: 'this.agentInitiated', constraints: [new Assert\Count(min: 1)])]
        #[Assert\Valid]
        public array $tokens = [],

        #[ApiProperty(description: 'Creates the host of an agent the first time it connects.')]
        public bool $createHostAuto = false,

        #[Assert\Valid]
        public array $hosts = [],
    ) {
    }
}
