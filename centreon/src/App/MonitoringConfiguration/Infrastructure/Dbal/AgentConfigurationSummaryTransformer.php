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

namespace App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\CmaConfigurationParameters;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentConfigurationSummary;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentPoller;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Reads the parameters without building them: a configuration stored with a value no longer accepted must not fail the
 * whole listing.
 *
 * @phpstan-import-type SummaryRowTypeAlias from DbalAgentConfigurationRepository
 *
 * @implements TransformerInterface<SummaryRowTypeAlias, AgentConfigurationSummary>
 */
final readonly class AgentConfigurationSummaryTransformer implements TransformerInterface
{
    /**
     * @param SummaryRowTypeAlias $from
     */
    public function transform(mixed $from): AgentConfigurationSummary
    {
        /** @var array<string, mixed> $parameters */
        $parameters = json_decode($from['ac_configuration'], associative: true, flags: JSON_THROW_ON_ERROR);

        return new AgentConfigurationSummary(
            id: new AgentConfigurationId($from['ac_id']),
            name: new AgentConfigurationName($from['ac_name']),
            type: AgentConfigurationTypeEnum::from($from['ac_type']),
            // Absent from the Telegraf parameters: a Telegraf agent always connects to the poller.
            isAgentInitiated: (bool) ($parameters[CmaConfigurationParameters::PARAM_AGENT_INITIATED] ?? true),
            pollers: new Collection($from['pollers'], AgentPoller::class),
        );
    }
}
