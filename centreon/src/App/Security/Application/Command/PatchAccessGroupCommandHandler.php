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

use App\Security\Application\Service\AccessGroupLinkGuard;
use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Event\AccessGroupDisabled;
use App\Security\Domain\Event\AccessGroupEnabled;
use App\Security\Domain\Event\AccessGroupEvent;
use App\Security\Domain\Event\AccessGroupUpdated;
use App\Security\Domain\Exception\AccessGroupAlreadyExistsException;
use App\Security\Domain\Exception\AccessGroupLinkTargetNotFoundException;
use App\Security\Domain\Exception\AccessGroupNotFoundException;
use App\Security\Domain\Repository\AccessGroupConfigurationRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class PatchAccessGroupCommandHandler
{
    public function __construct(
        private AccessGroupConfigurationRepository $repository,
        private AccessGroupLinkGuard $linkGuard,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws AccessGroupNotFoundException
     * @throws AccessGroupAlreadyExistsException
     * @throws AccessGroupLinkTargetNotFoundException
     */
    public function __invoke(PatchAccessGroupCommand $command): AccessGroup
    {
        $previous = $this->repository->getById($command->id);
        $accessGroup = $previous->with($command->name, $command->alias, $command->isActivated, $command->links);

        if (
            $accessGroup->name->value !== $previous->name->value
            && $this->repository->isNameUsed($accessGroup->name, $accessGroup->id())
        ) {
            throw AccessGroupAlreadyExistsException::withName($accessGroup->name->value);
        }

        $this->linkGuard->assertTargetsExist($accessGroup->links->without($previous->links));

        // The members who leave the group are concerned too, hence before and after the change.
        $this->repository->refreshMemberSessions($accessGroup->id());
        $this->repository->update($accessGroup, $previous);
        $this->repository->refreshMemberSessions($accessGroup->id());

        $this->eventBus->fire($this->createEvent($command, $accessGroup));

        return $accessGroup;
    }

    private function createEvent(PatchAccessGroupCommand $command, AccessGroup $accessGroup): AccessGroupEvent
    {
        $isStatusOnly = $command->isActivated !== null
            && ! $command->name instanceof AccessGroupName
            && $command->alias === null
            && $command->links === [];

        $eventClass = match (true) {
            ! $isStatusOnly => AccessGroupUpdated::class,
            $accessGroup->isActivated => AccessGroupEnabled::class,
            default => AccessGroupDisabled::class,
        };

        return $eventClass::of($accessGroup, $command->actor, $this->clock->now());
    }
}
