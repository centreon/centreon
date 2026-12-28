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

namespace Tests\App\MonitoringConfiguration\Application\EventHandler;

use App\MonitoringConfiguration\Application\EventHandler\AddAgentBrokerModuleEventHandler;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationCreated;
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationUpdated;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeEngineConfigurationRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class AddAgentBrokerModuleEventHandlerTest extends TestCase
{
    public function testItMakesTheEnginesLoadTheModule(): void
    {
        $repository = new FakeEngineConfigurationRepository();

        (new AddAgentBrokerModuleEventHandler($repository))($this->event('module.so'));

        self::assertSame([['module' => 'module.so', 'pollerIds' => [2, 3]]], $repository->brokerModules);
    }

    public function testItDoesNothingForAnAgentThatNeedsNone(): void
    {
        $repository = new FakeEngineConfigurationRepository();

        (new AddAgentBrokerModuleEventHandler($repository))($this->event(null));

        self::assertSame([], $repository->brokerModules);
    }

    public function testAfterAnUpdateItOnlyConcernsThePollersStillLinked(): void
    {
        $repository = new FakeEngineConfigurationRepository();

        (new AddAgentBrokerModuleEventHandler($repository))(new AgentConfigurationUpdated(
            id: new AgentConfigurationId(1),
            name: new AgentConfigurationName('agents'),
            type: AgentConfigurationTypeEnum::CMA,
            pollerIds: new Collection([new PollerId(2), new PollerId(3)], PollerId::class),
            actor: TestActingUsers::unrestricted(),
            firedAt: new \DateTimeImmutable(),
            linkedPollerIds: new Collection([new PollerId(3)], PollerId::class),
            brokerModule: 'module.so',
        ));

        self::assertSame([['module' => 'module.so', 'pollerIds' => [3]]], $repository->brokerModules);
    }

    private function event(?string $brokerModule): AgentConfigurationCreated
    {
        return new AgentConfigurationCreated(
            id: new AgentConfigurationId(1),
            name: new AgentConfigurationName('agents'),
            type: AgentConfigurationTypeEnum::CMA,
            pollerIds: new Collection([new PollerId(2), new PollerId(3)], PollerId::class),
            actor: TestActingUsers::unrestricted(),
            firedAt: new \DateTimeImmutable(),
            brokerModule: $brokerModule,
        );
    }
}
