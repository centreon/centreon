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

namespace App\ActivityLogging\Domain\Event;

use App\ActivityLogging\Domain\Factory\ServiceGroupActivityLogFactory;
use App\ActivityLogging\Domain\Repository\ActivityLogRepository;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupCreated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDeleted;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDisabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDuplicated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupEnabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupUpdated;
use App\Shared\Domain\Event\AsEventHandler;

#[AsEventHandler]
final readonly class LogServiceGroupEventHandler
{
    public function __construct(
        private ActivityLogRepository $repository,
        private ServiceGroupActivityLogFactory $factory,
    ) {
    }

    public function __invoke(ServiceGroupCreated|ServiceGroupUpdated|ServiceGroupEnabled|ServiceGroupDisabled|ServiceGroupDeleted|ServiceGroupDuplicated $event): void
    {
        $this->repository->add(match (true) {
            $event instanceof ServiceGroupCreated => $this->factory->createForCreation($event),
            $event instanceof ServiceGroupUpdated => $this->factory->createForUpdate($event),
            $event instanceof ServiceGroupEnabled => $this->factory->createForEnabling($event),
            $event instanceof ServiceGroupDisabled => $this->factory->createForDisabling($event),
            $event instanceof ServiceGroupDeleted => $this->factory->createForDeletion($event),
            $event instanceof ServiceGroupDuplicated => $this->factory->createForDuplication($event),
        });
    }
}
