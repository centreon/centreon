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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Service\AgentConfigurationReferencesChecker;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationDeleted;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class DeleteAgentConfigurationCommandHandler
{
    public function __construct(
        private AgentConfigurationRepository $repository,
        private AgentConfigurationReferencesChecker $references,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(DeleteAgentConfigurationCommand $command): void
    {
        $this->repository->lock($command->linkedPollerIds, $command->id);

        $agentConfiguration = $this->repository->findOne($command->id, $command->actor);
        if (! $agentConfiguration instanceof AgentConfiguration) {
            throw new AgentConfigurationNotFoundException(['id' => $command->id->value]);
        }

        if (! $command->mayManageCentral) {
            $this->references->assertNoCentral($agentConfiguration->pollerIds);
        }

        $this->repository->delete($agentConfiguration);

        $this->eventBus->fire(new AgentConfigurationDeleted(
            id: $agentConfiguration->id(),
            name: $agentConfiguration->name,
            type: $agentConfiguration->type,
            pollerIds: $agentConfiguration->pollerIds,
            actor: $command->actor,
            firedAt: $this->clock->now(),
        ));
    }
}
