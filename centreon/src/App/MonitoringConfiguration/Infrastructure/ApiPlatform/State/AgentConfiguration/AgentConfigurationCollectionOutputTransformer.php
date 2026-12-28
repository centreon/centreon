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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration;

use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentConfigurationSummary;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentPoller;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentConfigurationCollectionOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentPollerOutput;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @implements TransformerInterface<AgentConfigurationSummary, AgentConfigurationCollectionOutput>
 */
final readonly class AgentConfigurationCollectionOutputTransformer implements TransformerInterface
{
    /**
     * @param TransformerInterface<AgentPoller, AgentPollerOutput> $pollerTransformer
     */
    public function __construct(
        #[Autowire(service: AgentPollerOutputTransformer::class)]
        private TransformerInterface $pollerTransformer,
    ) {
    }

    public function transform(mixed $from): AgentConfigurationCollectionOutput
    {
        return new AgentConfigurationCollectionOutput(
            id: $from->id->value,
            name: $from->name->value,
            type: $from->type,
            isAgentInitiated: $from->isAgentInitiated,
            pollers: array_map($this->pollerTransformer->transform(...), array_values($from->pollers->toArray())),
        );
    }
}
