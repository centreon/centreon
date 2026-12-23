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

use App\Security\Domain\Event\MenuAccessDeleted;
use App\Security\Domain\Exception\MenuAccessNotFoundException;
use App\Security\Domain\Repository\MenuAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class DeleteMenuAccessCommandHandler
{
    public function __construct(
        private MenuAccessRepository $repository,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws MenuAccessNotFoundException
     */
    public function __invoke(DeleteMenuAccessCommand $command): void
    {
        $menuAccess = $this->repository->getById($command->id);

        // Its members can no longer be told once the menu access is gone.
        $this->repository->refreshMemberSessions($menuAccess->id());
        $this->repository->delete($menuAccess->id());

        $this->eventBus->fire(MenuAccessDeleted::of($menuAccess, $command->actor, $this->clock->now()));
    }
}
