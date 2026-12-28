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

namespace Tests\App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Command\UpdateAgentConfigurationCommand;
use App\MonitoringConfiguration\Application\Command\UpdateAgentConfigurationCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AbstractConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\ConnectionModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationUpdated;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationOnCentralException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationTypeCannotChangeException;
use App\MonitoringConfiguration\Domain\Exception\HostNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\PollerAlreadyLinkedToAgentConfigurationException;
use App\Shared\Domain\Collection;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class UpdateAgentConfigurationCommandHandlerTest extends AgentConfigurationCommandTestCase
{
    public function testItReplacesTheConfigurationAndTellsEveryPollerConcerned(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(pollerIds: [self::POLLER]);

        $this->handle($agentConfiguration->id(), $this->telegraf(2443), $this->pollerIds(self::OTHER_POLLER), 'renamed');

        self::assertSame([$agentConfiguration->id()->value], $this->repository->updatedIds);
        self::assertSame('renamed', $agentConfiguration->name->value);
        self::assertSame(ConnectionModeEnum::NO_TLS, $agentConfiguration->connectionMode);
        self::assertSame(2443, $agentConfiguration->configuration->getData()['conf_server_port']);
        self::assertSame([self::OTHER_POLLER], $this->values($agentConfiguration->pollerIds));

        $events = $this->eventBus->getDispatchedEvents(AgentConfigurationUpdated::class);
        self::assertCount(1, $events);
        self::assertSame([self::POLLER, self::OTHER_POLLER], $this->values($events[0]->pollerIds));
    }

    public function testItAcceptsItsOwnNameAndPollers(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration();

        $this->handle($agentConfiguration->id(), $this->telegraf(), $this->pollerIds(self::POLLER));

        self::assertSame([$agentConfiguration->id()->value], $this->repository->updatedIds);
    }

    public function testItIsUnknownWhenOneOfItsPollersIsOutOfTheScope(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(pollerIds: [self::POLLER, self::HIDDEN_POLLER]);

        $this->expectException(AgentConfigurationNotFoundException::class);
        $this->handle($agentConfiguration->id(), $this->telegraf(), $this->pollerIds(self::POLLER));
    }

    public function testItRefusesAnotherType(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration();

        try {
            $this->handle($agentConfiguration->id(), $this->centreonAgent(), $this->pollerIds(self::POLLER));
            self::fail('The type should be refused.');
        } catch (AgentConfigurationTypeCannotChangeException $exception) {
            self::assertSame(['centreonAgent'], array_keys($exception->criteria));
        }
        self::assertSame([], $this->repository->updatedIds);
    }

    public function testItRefusesTheNameAndThePollersOfAnotherConfiguration(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration();
        $this->seedAgentConfiguration('other', [self::OTHER_POLLER]);

        try {
            $this->handle($agentConfiguration->id(), $this->telegraf(), $this->pollerIds(self::POLLER), 'other');
            self::fail('The name should be refused.');
        } catch (AgentConfigurationAlreadyExistsException $exception) {
            self::assertSame(['name' => 'other'], $exception->criteria);
        }

        $this->expectException(PollerAlreadyLinkedToAgentConfigurationException::class);
        $this->handle($agentConfiguration->id(), $this->telegraf(), $this->pollerIds(self::OTHER_POLLER));
    }

    public function testItKeepsAConfigurationOfTheCentralForThoseWhoMayManageIt(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(pollerIds: [self::CENTRAL]);

        // Neither editing it nor taking the central away from it.
        $this->expectException(AgentConfigurationOnCentralException::class);
        $this->handle($agentConfiguration->id(), $this->telegraf(), $this->pollerIds(self::POLLER));
    }

    public function testItRefusesToAddTheCentral(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration();

        $this->expectException(AgentConfigurationOnCentralException::class);
        $this->handle($agentConfiguration->id(), $this->telegraf(), $this->pollerIds(self::POLLER, self::CENTRAL));
    }

    public function testItKeepsAStoredHostTheActorCannotSeeButAddsNone(): void
    {
        $this->seedHost(10);
        $this->seedHost(11);
        $agentConfiguration = $this->seedAgentConfiguration(configuration: $this->centreonAgent([10]));

        $this->handle($agentConfiguration->id(), $this->centreonAgent([10]), $this->pollerIds(self::POLLER));
        self::assertSame([$agentConfiguration->id()->value], $this->repository->updatedIds);

        $this->expectException(HostNotFoundException::class);
        $this->handle($agentConfiguration->id(), $this->centreonAgent([10, 11]), $this->pollerIds(self::POLLER));
    }

    /**
     * @param Collection<PollerId> $pollerIds
     */
    private function handle(
        AgentConfigurationId $id,
        AbstractConfigurationParameters $configuration,
        Collection $pollerIds,
        string $name = 'agents',
    ): AgentConfiguration {
        $handler = new UpdateAgentConfigurationCommandHandler($this->repository, $this->references, $this->eventBus, $this->clock);

        return $handler(new UpdateAgentConfigurationCommand(
            id: $id,
            name: new AgentConfigurationName($name),
            connectionMode: ConnectionModeEnum::NO_TLS,
            configuration: $configuration,
            pollerIds: $pollerIds,
            actor: TestActingUsers::restricted(self::ACTOR),
        ));
    }
}
