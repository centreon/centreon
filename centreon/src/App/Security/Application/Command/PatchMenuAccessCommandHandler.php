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

use App\Security\Application\Service\MenuAccessLinkGuard;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Event\MenuAccessDisabled;
use App\Security\Domain\Event\MenuAccessEnabled;
use App\Security\Domain\Event\MenuAccessUpdated;
use App\Security\Domain\Exception\MenuAccessAlreadyExistsException;
use App\Security\Domain\Exception\MenuAccessLinkNotFoundException;
use App\Security\Domain\Exception\MenuAccessNotFoundException;
use App\Security\Domain\Repository\MenuAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class PatchMenuAccessCommandHandler
{
    public function __construct(
        private MenuAccessRepository $repository,
        private MenuAccessLinkGuard $linkGuard,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws MenuAccessNotFoundException
     * @throws MenuAccessAlreadyExistsException
     * @throws MenuAccessLinkNotFoundException
     */
    public function __invoke(PatchMenuAccessCommand $command): MenuAccess
    {
        $previous = $this->repository->getById($command->id);
        $menuAccess = $previous->with(
            $command->name,
            $command->alias,
            $command->comment,
            $command->isActivated,
            $command->accessGroupIds,
            $command->pageRights,
        );

        $isSameContent = $menuAccess->hasSameContentAs($previous);

        if ($isSameContent && $menuAccess->isActivated === $previous->isActivated) {
            return $previous;
        }

        if (
            $menuAccess->name->value !== $previous->name->value
            && $this->repository->isNameUsed($menuAccess->name, $menuAccess->id())
        ) {
            throw MenuAccessAlreadyExistsException::withName($menuAccess->name->value);
        }

        $this->linkGuard->assertLinksExist($menuAccess, $previous);

        // The members of the groups no longer linked are concerned too, hence before and after the change.
        $this->repository->refreshMemberSessions($menuAccess->id());
        $this->repository->update($menuAccess, $previous);
        $this->repository->refreshMemberSessions($menuAccess->id());

        $eventClass = match (true) {
            ! $isSameContent => MenuAccessUpdated::class,
            $menuAccess->isActivated => MenuAccessEnabled::class,
            default => MenuAccessDisabled::class,
        };
        $this->eventBus->fire($eventClass::of($menuAccess, $command->actor, $this->clock->now()));

        return $menuAccess;
    }
}
