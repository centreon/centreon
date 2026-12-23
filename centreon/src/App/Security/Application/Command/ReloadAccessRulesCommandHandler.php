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

use App\Security\Domain\Repository\AccessRulesReloadRepository;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;

/**
 * A user who logged out in the meantime is left out: their next login loads their rights anyway.
 */
#[AsCommandHandler]
final readonly class ReloadAccessRulesCommandHandler
{
    public function __construct(
        private ResourceAccessRepository $resourceAccessRepository,
        private AccessRulesReloadRepository $repository,
    ) {
    }

    public function __invoke(ReloadAccessRulesCommand $command): void
    {
        $this->resourceAccessRepository->flagAllResourcesAsChanged();
        $this->repository->refreshSessions($command->userIds);
    }
}
