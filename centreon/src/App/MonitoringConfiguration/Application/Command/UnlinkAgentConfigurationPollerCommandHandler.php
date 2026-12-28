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
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationUpdated;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\LastAgentConfigurationPollerException;
use App\MonitoringConfiguration\Domain\Exception\PollerNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class UnlinkAgentConfigurationPollerCommandHandler
{
    public function __construct(
        private AgentConfigurationRepository $repository,
        private AgentConfigurationReferencesChecker $references,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(UnlinkAgentConfigurationPollerCommand $command): void
    {
        $this->repository->lock($command->linkedPollerIds, $command->id);

        $agentConfiguration = $this->repository->findOne($command->id, $command->actor);
        if (! $agentConfiguration instanceof AgentConfiguration) {
            throw new AgentConfigurationNotFoundException(['id' => $command->id->value]);
        }

        if (! $command->mayManageCentral) {
            $this->references->assertNoCentral($agentConfiguration->pollerIds);
        }

        if (! $agentConfiguration->isLinkedTo($command->pollerId)) {
            throw new PollerNotFoundException(['poller_id' => $command->pollerId->value]);
        }
        if (count($agentConfiguration->pollerIds) === 1) {
            throw LastAgentConfigurationPollerException::forPoller($command->pollerId);
        }

        $previousPollerIds = $agentConfiguration->pollerIds;
        $agentConfiguration->unlinkPoller($command->pollerId);
        $this->repository->unlinkPoller($agentConfiguration, $command->pollerId);

        $this->eventBus->fire(new AgentConfigurationUpdated(
            id: $agentConfiguration->id(),
            name: $agentConfiguration->name,
            type: $agentConfiguration->type,
            pollerIds: $previousPollerIds,
            actor: $command->actor,
            firedAt: $this->clock->now(),
            linkedPollerIds: $agentConfiguration->pollerIds,
            brokerModule: null,
        ));
    }
}
