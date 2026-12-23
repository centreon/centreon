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
use App\Security\Domain\Event\ResourceAccessCreated;
use App\Security\Domain\Exception\ResourceAccessAlreadyExistsException;
use App\Security\Domain\Exception\ResourceAccessLinkNotFoundException;
use App\Security\Domain\Repository\ResourceAccessConfigurationRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class CreateResourceAccessCommandHandler
{
    public function __construct(
        private ResourceAccessConfigurationRepository $repository,
        private ResourceAccessLinkGuard $linkGuard,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ResourceAccessAlreadyExistsException
     * @throws ResourceAccessLinkNotFoundException
     */
    public function __invoke(CreateResourceAccessCommand $command): ResourceAccess
    {
        if ($this->repository->isNameUsed($command->name)) {
            throw ResourceAccessAlreadyExistsException::withName($command->name->value);
        }

        $resourceAccess = new ResourceAccess(
            id: null,
            name: $command->name,
            description: $command->description,
            comment: $command->comment,
            isActivated: $command->isActivated,
            accessGroupIds: $command->accessGroupIds,
            targets: $command->targets,
        );
        $this->linkGuard->assertLinksExist($resourceAccess);

        $this->repository->add($resourceAccess);
        $this->repository->refreshMemberAccesses($resourceAccess->id());

        $this->eventBus->fire(ResourceAccessCreated::of($resourceAccess, $command->actor, $this->clock->now()));

        return $resourceAccess;
    }
}
