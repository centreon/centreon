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
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A certificate path without a leading slash is relative to /etc/pki/. What an agent connecting to the poller needs is
 * dropped unless `agentInitiated`, and the hosts unless `pollerInitiated`.
 */
#[Assert\Expression('this.agentInitiated or this.pollerInitiated', message: 'At least one connection mode must be enabled.')]
final readonly class CentreonAgentConfigurationInput
{
    private const MAX_TOKENS = 1000;
    private const MAX_HOSTS = 10000;

    /**
     * @param list<AgentTokenInput> $tokens
     * @param list<AgentHostInput> $hosts
     */
    public function __construct(
        #[ApiProperty(description: 'The agent connects to the poller.')]
        public bool $agentInitiated = false,

        #[ApiProperty(description: 'The poller connects to the agent.')]
        public bool $pollerInitiated = false,

        #[ApiProperty(description: 'From 1 to 65535. Mandatory when the agent connects to the poller.')]
        #[Assert\When(expression: 'this.agentInitiated', constraints: [new Assert\NotNull(), new Assert\Range(min: 1, max: 65535)])]
        public ?int $port = null,

        #[Assert\When(expression: 'this.agentInitiated', constraints: [new CertificateFile(anyExtensionWithoutTls: true)])]
        public ?string $otelPublicCertificate = null,

        #[Assert\When(expression: 'this.agentInitiated', constraints: [new CertificateFile(anyExtensionWithoutTls: true)])]
        public ?string $otelCaCertificate = null,

        #[Assert\When(expression: 'this.agentInitiated', constraints: [new CertificateFile(CertificateFile::PRIVATE_KEY_EXTENSIONS, anyExtensionWithoutTls: true)])]
        public ?string $otelPrivateKey = null,

        #[ApiProperty(description: 'Mandatory when the agent connects to the poller.')]
        #[Assert\When(expression: 'this.agentInitiated', constraints: [new Assert\Count(min: 1, max: self::MAX_TOKENS)])]
        public array $tokens = [],

        #[ApiProperty(description: 'Creates the host of an agent the first time it connects.')]
        public bool $createHostAuto = false,

        #[Assert\When(expression: 'this.pollerInitiated', constraints: [new Assert\Count(max: self::MAX_HOSTS)])]
        public array $hosts = [],
    ) {
    }

    /**
     * The entries of the enabled connections only: Assert\When cannot hold an Assert\Valid.
     */
    #[Assert\Callback]
    public function validateEntries(ExecutionContextInterface $context): void
    {
        $validator = $context->getValidator()->inContext($context);
        if ($this->agentInitiated && count($this->tokens) <= self::MAX_TOKENS) {
            $validator->atPath('tokens')->validate($this->tokens, new Assert\Valid());
        }
        if ($this->pollerInitiated && count($this->hosts) <= self::MAX_HOSTS) {
            $validator->atPath('hosts')->validate($this->hosts, new Assert\Valid());
        }
    }
}
