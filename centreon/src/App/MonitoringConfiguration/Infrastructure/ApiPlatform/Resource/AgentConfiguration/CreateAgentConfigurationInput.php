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
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\ConnectionModeEnum;
use App\MonitoringConfiguration\Infrastructure\Validator\NoControlCharacters;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectablePollers;
use App\MonitoringConfiguration\Infrastructure\Validator\UniqueAgentConfigurationName;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The type of the agent is the one whose parameters are given.
 */
#[Assert\Expression(
    '(this.telegraf === null) !== (this.centreonAgent === null)',
    message: 'The parameters of one type of agent, and only one, must be given.',
)]
final readonly class CreateAgentConfigurationInput
{
    /**
     * @param list<int> $pollerIds
     */
    public function __construct(
        #[ApiProperty(description: 'Trimmed. Unique among agent configurations, case-insensitively.')]
        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: AgentConfigurationName::MAX_LENGTH, normalizer: 'trim'),
            new NoControlCharacters(),
            new UniqueAgentConfigurationName(),
        ])]
        public ?string $name = null,

        public ConnectionModeEnum $connectionMode = ConnectionModeEnum::SECURE,

        #[ApiProperty(description: 'A poller belongs to one agent configuration at most.')]
        #[Assert\Sequentially([new Assert\Count(min: 1), new IdList(), new SelectablePollers(mustBeFree: true)])]
        public array $pollerIds = [],

        #[ApiProperty(description: 'The parameters of a Telegraf agent.')]
        #[Assert\Valid]
        public ?TelegrafConfigurationInput $telegraf = null,

        #[ApiProperty(description: 'The parameters of a Centreon Monitoring Agent.')]
        #[Assert\Valid]
        public ?CentreonAgentConfigurationInput $centreonAgent = null,
    ) {
    }
}
