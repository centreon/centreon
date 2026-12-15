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

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDeleted;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\ServiceGroupRepository;
use App\Security\Domain\Repository\DatasetRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class DeleteServiceGroupCommandHandler
{
    public function __construct(
        private ServiceGroupRepository $repository,
        private DatasetRepository $datasetRepository,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(DeleteServiceGroupCommand $command): void
    {
        $serviceGroup = $this->repository->findOne($command->id, $command->actor);
        if (! $serviceGroup instanceof ServiceGroup) {
            throw new ServiceGroupNotFoundException([$command->id->value]);
        }

        // Read before the deletion, which takes the group's rows away.
        $previousPollerIds = $this->repository->findPollerIdsToFlag($serviceGroup->id());
        // The ACL resources that held the group must be recomputed for every access group, not only the actor's.
        $this->datasetRepository->unlinkServiceGroup($serviceGroup->id());
        $this->repository->remove($serviceGroup);

        $this->eventBus->fire(new ServiceGroupDeleted(
            $serviceGroup->id(),
            $serviceGroup->name,
            $previousPollerIds,
            $command->actor,
            $this->clock->now(),
        ));
    }
}
