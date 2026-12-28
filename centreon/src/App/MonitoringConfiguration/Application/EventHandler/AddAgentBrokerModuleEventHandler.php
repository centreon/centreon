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

namespace App\MonitoringConfiguration\Application\EventHandler;

use App\MonitoringConfiguration\Domain\Event\AgentConfigurationCreated;
use App\MonitoringConfiguration\Domain\Event\AgentConfigurationUpdated;
use App\MonitoringConfiguration\Domain\Repository\EngineConfigurationRepository;
use App\Shared\Domain\Event\AsEventHandler;

/**
 * The engine of a poller receives the agents' data through a module it has to load.
 */
#[AsEventHandler]
final readonly class AddAgentBrokerModuleEventHandler
{
    public function __construct(
        private EngineConfigurationRepository $repository,
    ) {
    }

    public function __invoke(AgentConfigurationCreated|AgentConfigurationUpdated $event): void
    {
        if ($event->brokerModule !== null) {
            $this->repository->addMissingBrokerModule(
                $event->brokerModule,
                $event instanceof AgentConfigurationUpdated ? $event->linkedPollerIds : $event->pollerIds,
            );
        }
    }
}
