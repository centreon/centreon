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
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\TelegrafConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationUpdated;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationOnCentralException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationTypeCannotChangeException;
use App\MonitoringConfiguration\Domain\Exception\AgentTokenNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\HiddenAgentHostsException;
use App\MonitoringConfiguration\Domain\Exception\HostNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\PollerAlreadyLinkedToAgentConfigurationException;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentTokenReference;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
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
        self::assertSame([self::OTHER_POLLER], $this->values($events[0]->linkedPollerIds));
        self::assertSame(TelegrafConfigurationParameters::BROKER_DIRECTIVE, $events[0]->brokerModule);
        self::assertSame([['pollerIds' => [self::POLLER, self::OTHER_POLLER], 'id' => $agentConfiguration->id()->value]], $this->repository->locks);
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

    public function testItPutsBackTheHostsTheActorCannotAccess(): void
    {
        $this->seedHost(10);
        $this->seedHost(11);
        $this->resourceAccess->accessibleHostIds = new Collection([new HostId(10)], HostId::class);
        $agentConfiguration = $this->seedAgentConfiguration(configuration: $this->centreonAgent([10, 11], $this->expiredToken()));

        $this->handle($agentConfiguration->id(), $this->centreonAgent([10], address: '10.0.0.2'), $this->pollerIds(self::POLLER));

        self::assertSame([[10, '10.0.0.2', 'token'], [11, '10.0.0.1', 'expired']], $this->hosts($agentConfiguration));
    }

    public function testItRefusesAHostTheActorCannotAccessEvenAStoredOne(): void
    {
        $this->seedHost(10);
        $agentConfiguration = $this->seedAgentConfiguration(configuration: $this->centreonAgent([10]));

        $this->expectException(HostNotFoundException::class);
        $this->handle($agentConfiguration->id(), $this->centreonAgent([10]), $this->pollerIds(self::POLLER));
    }

    public function testItKeepsTheConnectionUsedByHostsTheActorCannotAccess(): void
    {
        $this->seedHost(10);
        $agentConfiguration = $this->seedAgentConfiguration(configuration: $this->centreonAgent([10]));

        try {
            $this->handle($agentConfiguration->id(), $this->centreonAgent(), $this->pollerIds(self::POLLER));
            self::fail('Disabling the connection should be refused.');
        } catch (HiddenAgentHostsException $exception) {
            self::assertSame(['centreonAgent' => 1], $exception->criteria);
        }
        self::assertSame([], $this->repository->updatedIds);
    }

    public function testAStoredHostThatWasDeletedDoesNotKeepTheConnection(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(configuration: $this->centreonAgent([10]));

        $this->handle($agentConfiguration->id(), $this->centreonAgent(), $this->pollerIds(self::POLLER));

        self::assertSame([], $this->hosts($agentConfiguration));
    }

    public function testAStoredHostThatWasDeletedCanBeKeptOrRemoved(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(configuration: $this->centreonAgent([10, 11]));

        $this->handle($agentConfiguration->id(), $this->centreonAgent([10]), $this->pollerIds(self::POLLER), actor: TestActingUsers::unrestricted(self::ACTOR));

        self::assertSame([[10, '10.0.0.1', 'token']], $this->hosts($agentConfiguration));
    }

    public function testItAcceptsATokenOnlyWhereItIsAlreadyStored(): void
    {
        $this->seedHost(10);
        $this->seedHost(11);
        $this->resourceAccess->accessibleHostIds = new Collection([new HostId(10), new HostId(11)], HostId::class);
        $expired = $this->expiredToken();
        $agentConfiguration = $this->seedAgentConfiguration(configuration: $this->centreonAgent([10], $expired));

        $this->handle($agentConfiguration->id(), $this->centreonAgent([10], $expired), $this->pollerIds(self::POLLER));
        self::assertSame([$agentConfiguration->id()->value], $this->repository->updatedIds);

        $this->expectException(AgentTokenNotFoundException::class);
        $this->handle($agentConfiguration->id(), $this->centreonAgent([10, 11], $expired), $this->pollerIds(self::POLLER));
    }

    private function expiredToken(): AgentTokenReference
    {
        return new AgentTokenReference('expired', new UserId(99));
    }

    /**
     * @return list<array{int, string, string}> the id, the address and the token name of each host
     */
    private function hosts(AgentConfiguration $agentConfiguration): array
    {
        /** @var list<array{id: int, address: string, token: array{name: string}}> $hosts */
        $hosts = $agentConfiguration->configuration->getData()['hosts'];

        return array_map(static fn (array $host): array => [$host['id'], $host['address'], $host['token']['name']], $hosts);
    }

    /**
     * @param Collection<PollerId> $pollerIds
     */
    private function handle(
        AgentConfigurationId $id,
        AbstractConfigurationParameters $configuration,
        Collection $pollerIds,
        string $name = 'agents',
        ?ActingUser $actor = null,
    ): AgentConfiguration {
        $handler = new UpdateAgentConfigurationCommandHandler($this->repository, $this->references, $this->eventBus, $this->clock);

        return $handler(new UpdateAgentConfigurationCommand(
            id: $id,
            name: new AgentConfigurationName($name),
            connectionMode: ConnectionModeEnum::NO_TLS,
            configuration: $configuration,
            pollerIds: $pollerIds,
            actor: $actor ?? TestActingUsers::restricted(self::ACTOR),
            linkedPollerIds: $this->repository->findPollerIds($id),
        ));
    }
}
