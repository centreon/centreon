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

use App\MonitoringConfiguration\Application\Command\CreateAgentConfigurationCommand;
use App\MonitoringConfiguration\Application\Command\CreateAgentConfigurationCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AbstractConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\CmaConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\ConnectionModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationCreated;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationOnCentralException;
use App\MonitoringConfiguration\Domain\Exception\AgentTokenNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\HostNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\PollerAlreadyLinkedToAgentConfigurationException;
use App\MonitoringConfiguration\Domain\Exception\PollerNotFoundException;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentTokenReference;
use App\Security\Domain\Aggregate\UserId;
use App\Shared\Domain\Collection;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class CreateAgentConfigurationCommandHandlerTest extends AgentConfigurationCommandTestCase
{
    public function testItStoresTheConfigurationAndTellsIt(): void
    {
        $agentConfiguration = $this->handle($this->pollerIds(self::POLLER, self::OTHER_POLLER, self::POLLER));

        self::assertSame($agentConfiguration, $this->repository->agentConfigurations[$agentConfiguration->id()->value]);
        self::assertSame(AgentConfigurationTypeEnum::CMA, $agentConfiguration->type);
        self::assertSame([self::POLLER, self::OTHER_POLLER], $this->values($agentConfiguration->pollerIds));

        self::assertSame([['pollerIds' => [self::POLLER, self::OTHER_POLLER, self::POLLER], 'id' => null]], $this->repository->locks);

        $events = $this->eventBus->getDispatchedEvents(AgentConfigurationCreated::class);
        self::assertCount(1, $events);
        self::assertSame([self::POLLER, self::OTHER_POLLER], $this->values($events[0]->pollerIds));
        self::assertSame(CmaConfigurationParameters::BROKER_MODULE_DIRECTIVE, $events[0]->brokerModule);
        self::assertSame(self::ACTOR, $events[0]->actor->userId->value);
        self::assertEquals($this->clock->now(), $events[0]->firedAt());
    }

    public function testItRefusesAPollerOutOfTheScopeLikeAnUnknownOne(): void
    {
        foreach ([self::HIDDEN_POLLER, 99] as $pollerId) {
            try {
                $this->handle($this->pollerIds(self::POLLER, $pollerId));
                self::fail('The poller should be refused.');
            } catch (PollerNotFoundException $exception) {
                self::assertSame(['pollerIds' => [$pollerId]], $exception->criteria);
            }
        }

        self::assertSame([], $this->repository->agentConfigurations);
    }

    public function testItKeepsTheCentralForThoseWhoMayManageIt(): void
    {
        $this->handle($this->pollerIds(self::CENTRAL), mayManageCentral: true);
        self::assertCount(1, $this->repository->agentConfigurations);

        $this->expectException(AgentConfigurationOnCentralException::class);
        $this->handle($this->pollerIds(self::CENTRAL), name: 'other', mayManageCentral: false);
    }

    public function testItRefusesAPollerOfAnotherConfiguration(): void
    {
        $this->seedAgentConfiguration('existing', [self::OTHER_POLLER]);

        try {
            $this->handle($this->pollerIds(self::POLLER, self::OTHER_POLLER));
            self::fail('The poller should be refused.');
        } catch (PollerAlreadyLinkedToAgentConfigurationException $exception) {
            self::assertSame(['pollerIds' => [self::OTHER_POLLER]], $exception->criteria);
        }
    }

    public function testItRefusesANameAlreadyUsed(): void
    {
        $this->seedAgentConfiguration('agents', [self::OTHER_POLLER]);

        $this->expectException(AgentConfigurationAlreadyExistsException::class);
        $this->handle($this->pollerIds(self::POLLER));
    }

    public function testItRefusesAHostTheActorCannotSee(): void
    {
        $this->seedHost(10);
        $this->seedHost(11);
        $this->resourceAccess->accessibleHostIds = new Collection([new HostId(10)], HostId::class);

        $this->handle($this->pollerIds(self::POLLER), $this->centreonAgent([10]));

        $this->expectException(HostNotFoundException::class);
        $this->handle($this->pollerIds(self::OTHER_POLLER), $this->centreonAgent([10, 11]), name: 'other');
    }

    public function testItRefusesATokenThatIsNotUsable(): void
    {
        $revokedToken = new AgentTokenReference('revoked', new UserId(self::ACTOR));

        try {
            $this->handle($this->pollerIds(self::POLLER), $this->centreonAgent(token: $revokedToken), mayUseEveryToken: true);
            self::fail('The token should be refused.');
        } catch (AgentTokenNotFoundException $exception) {
            self::assertSame(['centreonAgent' => ['revoked']], $exception->criteria);
        }
        self::assertEquals([$this->clock->now()], $this->tokenRepository->moments);
    }

    public function testItKeepsTheTokensOfOthersForThoseWhoMayUseThem(): void
    {
        $token = $this->usableToken('someone-else', 99);
        $this->handle($this->pollerIds(self::POLLER), $this->centreonAgent(token: $token), mayUseEveryToken: true);
        self::assertCount(1, $this->repository->agentConfigurations);

        $this->expectException(AgentTokenNotFoundException::class);
        $this->handle($this->pollerIds(self::OTHER_POLLER), $this->centreonAgent(token: $token), name: 'other');
    }

    /**
     * @param Collection<PollerId> $pollerIds
     */
    private function handle(
        Collection $pollerIds,
        ?AbstractConfigurationParameters $configuration = null,
        string $name = 'agents',
        bool $mayManageCentral = false,
        bool $mayUseEveryToken = false,
    ): AgentConfiguration {
        $handler = new CreateAgentConfigurationCommandHandler($this->repository, $this->references, $this->eventBus, $this->clock);

        return $handler(new CreateAgentConfigurationCommand(
            name: new AgentConfigurationName($name),
            connectionMode: ConnectionModeEnum::SECURE,
            configuration: $configuration ?? $this->centreonAgent(),
            pollerIds: $pollerIds,
            actor: TestActingUsers::restricted(self::ACTOR),
            mayManageCentral: $mayManageCentral,
            mayUseEveryToken: $mayUseEveryToken,
        ));
    }
}
