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

use App\MonitoringConfiguration\Application\Command\UnlinkAgentConfigurationPollerCommand;
use App\MonitoringConfiguration\Application\Command\UnlinkAgentConfigurationPollerCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationUpdated;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationOnCentralException;
use App\MonitoringConfiguration\Domain\Exception\LastAgentConfigurationPollerException;
use App\MonitoringConfiguration\Domain\Exception\PollerNotFoundException;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class UnlinkAgentConfigurationPollerCommandHandlerTest extends AgentConfigurationCommandTestCase
{
    public function testItRemovesThePollerAndTellsEveryPollerConcerned(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(pollerIds: [self::POLLER, self::OTHER_POLLER]);

        $this->handle($agentConfiguration->id(), self::POLLER);

        self::assertSame([self::POLLER], $this->repository->unlinkedPollerIds);
        self::assertSame([], $this->repository->updatedIds);
        self::assertSame([['pollerIds' => [self::POLLER, self::OTHER_POLLER], 'id' => $agentConfiguration->id()->value]], $this->repository->locks);
        self::assertSame([self::OTHER_POLLER], $this->values($agentConfiguration->pollerIds));
        $events = $this->eventBus->getDispatchedEvents(AgentConfigurationUpdated::class);
        self::assertCount(1, $events);
        self::assertSame([self::POLLER, self::OTHER_POLLER], $this->values($events[0]->pollerIds));
        self::assertSame([self::OTHER_POLLER], $this->values($events[0]->linkedPollerIds));
        self::assertNull($events[0]->brokerModule);
    }

    public function testItKeepsTheLastPoller(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration();

        $this->expectException(LastAgentConfigurationPollerException::class);
        $this->handle($agentConfiguration->id(), self::POLLER);
    }

    public function testItRefusesAPollerThatIsNotLinked(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration();

        $this->expectException(PollerNotFoundException::class);
        $this->handle($agentConfiguration->id(), self::OTHER_POLLER);
    }

    public function testItIsUnknownWhenOneOfItsPollersIsOutOfTheScope(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(pollerIds: [self::POLLER, self::HIDDEN_POLLER]);

        $this->expectException(AgentConfigurationNotFoundException::class);
        $this->handle($agentConfiguration->id(), self::POLLER);
    }

    public function testItKeepsAConfigurationOfTheCentralForThoseWhoMayManageIt(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(pollerIds: [self::CENTRAL, self::POLLER]);

        $this->expectException(AgentConfigurationOnCentralException::class);
        $this->handle($agentConfiguration->id(), self::POLLER);
    }

    private function handle(AgentConfigurationId $id, int $pollerId): void
    {
        $handler = new UnlinkAgentConfigurationPollerCommandHandler($this->repository, $this->references, $this->eventBus, $this->clock);

        $handler(new UnlinkAgentConfigurationPollerCommand($id, new PollerId($pollerId), TestActingUsers::restricted(self::ACTOR), $this->repository->findPollerIds($id)));
    }
}
