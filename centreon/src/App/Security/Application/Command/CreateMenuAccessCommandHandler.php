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
use App\Security\Domain\Event\MenuAccessCreated;
use App\Security\Domain\Exception\MenuAccessAlreadyExistsException;
use App\Security\Domain\Exception\MenuAccessLinkNotFoundException;
use App\Security\Domain\Repository\MenuAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class CreateMenuAccessCommandHandler
{
    public function __construct(
        private MenuAccessRepository $repository,
        private MenuAccessLinkGuard $linkGuard,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws MenuAccessAlreadyExistsException
     * @throws MenuAccessLinkNotFoundException
     */
    public function __invoke(CreateMenuAccessCommand $command): MenuAccess
    {
        if ($this->repository->isNameUsed($command->name)) {
            throw MenuAccessAlreadyExistsException::withName($command->name->value);
        }

        $menuAccess = new MenuAccess(
            id: null,
            name: $command->name,
            alias: $command->alias,
            comment: $command->comment,
            isActivated: $command->isActivated,
            accessGroupIds: $command->accessGroupIds,
            pageRights: $command->pageRights,
        );
        $this->linkGuard->assertLinksExist($menuAccess);

        $this->repository->add($menuAccess);
        $this->repository->refreshMemberSessions($menuAccess->id());

        $this->eventBus->fire(MenuAccessCreated::of($menuAccess, $command->actor, $this->clock->now()));

        return $menuAccess;
    }
}
