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

use App\Security\Domain\Exception\SessionUserNotFoundException;
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Repository\SessionUserRepository;
use App\Security\Domain\Repository\UserSessionRepository;
use App\Shared\Application\Command\AsCommandHandler;

/**
 * A user without any session is left as is: they are logged out already.
 */
#[AsCommandHandler]
final readonly class CloseUserSessionsCommandHandler
{
    public function __construct(
        private SessionUserRepository $users,
        private UserSessionRepository $sessions,
    ) {
    }

    /**
     * @throws SessionUserNotFoundException
     *
     * @return int the number of sessions ended
     */
    public function __invoke(CloseUserSessionsCommand $command): int
    {
        if (! $this->users->find($command->userId) instanceof SessionUser) {
            throw new SessionUserNotFoundException($command->userId);
        }

        return $this->sessions->deleteByUser($command->userId);
    }
}
