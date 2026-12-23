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
use App\Security\Domain\Event\AccessGroupCreated;
use App\Security\Domain\Exception\AccessGroupAlreadyExistsException;
use App\Security\Domain\Exception\AccessGroupLinkTargetNotFoundException;
use App\Security\Domain\Repository\AccessGroupConfigurationRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class CreateAccessGroupCommandHandler
{
    public function __construct(
        private AccessGroupConfigurationRepository $repository,
        private AccessGroupLinkGuard $linkGuard,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws AccessGroupAlreadyExistsException
     * @throws AccessGroupLinkTargetNotFoundException
     */
    public function __invoke(CreateAccessGroupCommand $command): AccessGroup
    {
        if ($this->repository->isNameUsed($command->name)) {
            throw AccessGroupAlreadyExistsException::withName($command->name->value);
        }

        $this->linkGuard->assertTargetsExist($command->links);

        $accessGroup = new AccessGroup(
            id: null,
            name: $command->name,
            alias: $command->alias,
            isActivated: $command->isActivated,
            links: $command->links,
        );
        $this->repository->add($accessGroup);
        $this->repository->refreshMemberSessions($accessGroup->id());

        $this->eventBus->fire(AccessGroupCreated::of($accessGroup, $command->actor, $this->clock->now()));

        return $accessGroup;
    }
}
