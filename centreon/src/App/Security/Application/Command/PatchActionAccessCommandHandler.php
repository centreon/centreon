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
use App\Security\Domain\Event\ActionAccessDisabled;
use App\Security\Domain\Event\ActionAccessEnabled;
use App\Security\Domain\Event\ActionAccessUpdated;
use App\Security\Domain\Exception\ActionAccessAlreadyExistsException;
use App\Security\Domain\Exception\ActionAccessLinkNotFoundException;
use App\Security\Domain\Exception\ActionAccessNotFoundException;
use App\Security\Domain\Repository\ActionAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class PatchActionAccessCommandHandler
{
    public function __construct(
        private ActionAccessRepository $repository,
        private ActionAccessLinkGuard $linkGuard,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ActionAccessNotFoundException
     * @throws ActionAccessAlreadyExistsException
     * @throws ActionAccessLinkNotFoundException
     */
    public function __invoke(PatchActionAccessCommand $command): ActionAccess
    {
        $previous = $this->repository->getById($command->id);
        $actionAccess = $previous->with(
            $command->name,
            $command->description,
            $command->isActivated,
            $command->accessGroupIds,
            $command->actions,
        );

        $isSameContent = $actionAccess->hasSameContentAs($previous);

        if ($isSameContent && $actionAccess->isActivated === $previous->isActivated) {
            return $previous;
        }

        if (
            $actionAccess->name->value !== $previous->name->value
            && $this->repository->isNameUsed($actionAccess->name, $actionAccess->id())
        ) {
            throw ActionAccessAlreadyExistsException::withName($actionAccess->name->value);
        }

        $this->linkGuard->assertLinksExist($actionAccess, $previous);

        // The members of the groups no longer linked are concerned too, hence before and after the change.
        $this->repository->refreshMemberSessions($actionAccess->id());
        $this->repository->update($actionAccess, $previous);
        $this->repository->refreshMemberSessions($actionAccess->id());

        $eventClass = match (true) {
            ! $isSameContent => ActionAccessUpdated::class,
            $actionAccess->isActivated => ActionAccessEnabled::class,
            default => ActionAccessDisabled::class,
        };
        $this->eventBus->fire($eventClass::of($actionAccess, $command->actor, $this->clock->now()));

        return $actionAccess;
    }
}
