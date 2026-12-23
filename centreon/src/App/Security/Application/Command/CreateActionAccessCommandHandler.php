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

use App\Security\Application\Service\ActionAccessLinkGuard;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Event\ActionAccessCreated;
use App\Security\Domain\Exception\ActionAccessAlreadyExistsException;
use App\Security\Domain\Exception\ActionAccessLinkNotFoundException;
use App\Security\Domain\Repository\ActionAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class CreateActionAccessCommandHandler
{
    public function __construct(
        private ActionAccessRepository $repository,
        private ActionAccessLinkGuard $linkGuard,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ActionAccessAlreadyExistsException
     * @throws ActionAccessLinkNotFoundException
     */
    public function __invoke(CreateActionAccessCommand $command): ActionAccess
    {
        if ($this->repository->isNameUsed($command->name)) {
            throw ActionAccessAlreadyExistsException::withName($command->name->value);
        }

        $actionAccess = new ActionAccess(
            id: null,
            name: $command->name,
            description: $command->description,
            isActivated: $command->isActivated,
            accessGroupIds: $command->accessGroupIds,
            actions: $command->actions,
        );
        $this->linkGuard->assertLinksExist($actionAccess);

        $this->repository->add($actionAccess);
        $this->repository->refreshMemberSessions($actionAccess->id());

        $this->eventBus->fire(ActionAccessCreated::of($actionAccess, $command->actor, $this->clock->now()));

        return $actionAccess;
    }
}
