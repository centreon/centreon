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
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationUpdated;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationTypeCannotChangeException;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class UpdateAgentConfigurationCommandHandler
{
    public function __construct(
        private AgentConfigurationRepository $repository,
        private AgentConfigurationReferencesChecker $references,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(UpdateAgentConfigurationCommand $command): AgentConfiguration
    {
        $this->repository->lock($this->merge($command->linkedPollerIds, $command->pollerIds), $command->id);

        $agentConfiguration = $this->repository->findOne($command->id, $command->actor);
        if (! $agentConfiguration instanceof AgentConfiguration) {
            throw new AgentConfigurationNotFoundException(['id' => $command->id->value]);
        }

        if (! $command->mayManageCentral) {
            $this->references->assertNoCentral($agentConfiguration->pollerIds);
        }

        if ($command->configuration->type() !== $agentConfiguration->type) {
            throw AgentConfigurationTypeCannotChangeException::forField(match ($command->configuration->type()) {
                AgentConfigurationTypeEnum::TELEGRAF => 'telegraf',
                AgentConfigurationTypeEnum::CMA => 'centreonAgent',
            });
        }

        $this->references->assertPollersAccessible($command->pollerIds, $command->actor);
        if (! $command->mayManageCentral) {
            $this->references->assertNoCentral($command->pollerIds);
        }
        $this->references->assertPollersFree($command->pollerIds, $agentConfiguration->id());
        $this->references->assertHostsAccessible($command->configuration, $command->actor, $agentConfiguration->configuration);
        $this->references->assertTokensUsable($command->configuration, $command->actor, $command->mayUseEveryToken, $agentConfiguration->configuration);

        $configuration = $this->references->keepHiddenHosts($command->configuration, $command->actor, $agentConfiguration->configuration);

        if ($this->repository->isNameUsed($command->name, $agentConfiguration->id())) {
            throw AgentConfigurationAlreadyExistsException::forName($command->name->value);
        }

        $previousPollerIds = $agentConfiguration->pollerIds;
        $agentConfiguration->update(
            $command->name,
            $command->connectionMode,
            $configuration,
            $command->pollerIds,
        );
        $this->repository->update($agentConfiguration);

        $this->eventBus->fire(new AgentConfigurationUpdated(
            id: $agentConfiguration->id(),
            name: $agentConfiguration->name,
            type: $agentConfiguration->type,
            pollerIds: $this->merge($previousPollerIds, $agentConfiguration->pollerIds),
            actor: $command->actor,
            firedAt: $this->clock->now(),
            linkedPollerIds: $agentConfiguration->pollerIds,
            brokerModule: $agentConfiguration->configuration->getBrokerDirective(),
        ));

        return $agentConfiguration;
    }

    /**
     * @param Collection<PollerId> $previousPollerIds
     * @param Collection<PollerId> $pollerIds
     *
     * @return Collection<PollerId>
     */
    private function merge(Collection $previousPollerIds, Collection $pollerIds): Collection
    {
        $merged = [];
        foreach ([...$previousPollerIds->toArray(), ...$pollerIds->toArray()] as $pollerId) {
            $merged[$pollerId->value] = $pollerId;
        }

        return new Collection(array_values($merged), PollerId::class);
    }
}
