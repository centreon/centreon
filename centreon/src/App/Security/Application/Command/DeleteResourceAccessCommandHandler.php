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

namespace App\Security\Application\Command;

use App\Security\Domain\Event\ResourceAccessDeleted;
use App\Security\Domain\Exception\ResourceAccessNotFoundException;
use App\Security\Domain\Repository\ResourceAccessConfigurationRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class DeleteResourceAccessCommandHandler
{
    public function __construct(
        private ResourceAccessConfigurationRepository $repository,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ResourceAccessNotFoundException
     */
    public function __invoke(DeleteResourceAccessCommand $command): void
    {
        $resourceAccess = $this->repository->getById($command->id);

        // Its members can no longer be told once the resource access is gone.
        $this->repository->refreshMemberAccesses($resourceAccess->id());
        $this->repository->delete($resourceAccess->id());

        $this->eventBus->fire(ResourceAccessDeleted::of($resourceAccess, $command->actor, $this->clock->now()));
    }
}
