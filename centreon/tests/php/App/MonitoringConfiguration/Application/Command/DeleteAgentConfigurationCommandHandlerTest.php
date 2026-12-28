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

use App\MonitoringConfiguration\Application\Command\DeleteAgentConfigurationCommand;
use App\MonitoringConfiguration\Application\Command\DeleteAgentConfigurationCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationDeleted;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationOnCentralException;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DeleteAgentConfigurationCommandHandlerTest extends AgentConfigurationCommandTestCase
{
    public function testItDeletesTheConfigurationAndTellsIt(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(pollerIds: [self::POLLER, self::OTHER_POLLER]);

        $this->handle($agentConfiguration->id());

        self::assertSame([], $this->repository->agentConfigurations);
        self::assertSame([['pollerIds' => [self::POLLER, self::OTHER_POLLER], 'id' => $agentConfiguration->id()->value]], $this->repository->locks);
        $events = $this->eventBus->getDispatchedEvents(AgentConfigurationDeleted::class);
        self::assertCount(1, $events);
        self::assertSame([self::POLLER, self::OTHER_POLLER], $this->values($events[0]->pollerIds));
    }

    public function testItIsUnknownWhenOneOfItsPollersIsOutOfTheScope(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(pollerIds: [self::POLLER, self::HIDDEN_POLLER]);

        $this->expectException(AgentConfigurationNotFoundException::class);
        $this->handle($agentConfiguration->id());
    }

    public function testItKeepsAConfigurationOfTheCentralForThoseWhoMayManageIt(): void
    {
        $agentConfiguration = $this->seedAgentConfiguration(pollerIds: [self::CENTRAL, self::POLLER]);

        try {
            $this->handle($agentConfiguration->id());
            self::fail('The deletion should be refused.');
        } catch (AgentConfigurationOnCentralException) {
            self::assertCount(1, $this->repository->agentConfigurations);
        }

        $this->handle($agentConfiguration->id(), mayManageCentral: true);
        self::assertSame([], $this->repository->agentConfigurations);
    }

    private function handle(AgentConfigurationId $id, bool $mayManageCentral = false): void
    {
        $handler = new DeleteAgentConfigurationCommandHandler($this->repository, $this->references, $this->eventBus, $this->clock);

        $handler(new DeleteAgentConfigurationCommand($id, TestActingUsers::restricted(self::ACTOR), $this->repository->findPollerIds($id), $mayManageCentral));
    }
}
