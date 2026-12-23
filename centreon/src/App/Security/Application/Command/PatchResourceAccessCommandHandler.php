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

use App\Security\Application\Service\ResourceAccessLinkGuard;
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Event\ResourceAccessDisabled;
use App\Security\Domain\Event\ResourceAccessEnabled;
use App\Security\Domain\Event\ResourceAccessUpdated;
use App\Security\Domain\Exception\ResourceAccessAlreadyExistsException;
use App\Security\Domain\Exception\ResourceAccessLinkNotFoundException;
use App\Security\Domain\Exception\ResourceAccessNotFoundException;
use App\Security\Domain\Repository\ResourceAccessConfigurationRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class PatchResourceAccessCommandHandler
{
    public function __construct(
        private ResourceAccessConfigurationRepository $repository,
        private ResourceAccessLinkGuard $linkGuard,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ResourceAccessNotFoundException
     * @throws ResourceAccessAlreadyExistsException
     * @throws ResourceAccessLinkNotFoundException
     */
    public function __invoke(PatchResourceAccessCommand $command): ResourceAccess
    {
        $previous = $this->repository->getById($command->id);
        $resourceAccess = $previous->with(
            $command->name,
            $command->description,
            $command->comment,
            $command->isActivated,
            $command->accessGroupIds,
            $previous->targets->replacing($command->targetIds, $command->includesAll),
        );

        $isSameContent = $resourceAccess->hasSameContentAs($previous);

        if ($isSameContent && $resourceAccess->isActivated === $previous->isActivated) {
            return $previous;
        }

        if (
            $resourceAccess->name->value !== $previous->name->value
            && $this->repository->isNameUsed($resourceAccess->name, $resourceAccess->id())
        ) {
            throw ResourceAccessAlreadyExistsException::withName($resourceAccess->name->value);
        }

        $this->linkGuard->assertLinksExist($resourceAccess, $previous);

        // The members of the groups no longer linked are concerned too, hence before and after the change.
        $this->repository->refreshMemberAccesses($resourceAccess->id());
        $this->repository->update($resourceAccess, $previous);
        $this->repository->refreshMemberAccesses($resourceAccess->id());

        $eventClass = match (true) {
            ! $isSameContent => ResourceAccessUpdated::class,
            $resourceAccess->isActivated => ResourceAccessEnabled::class,
            default => ResourceAccessDisabled::class,
        };
        $this->eventBus->fire($eventClass::of($resourceAccess, $command->actor, $this->clock->now()));

        return $resourceAccess;
    }
}
