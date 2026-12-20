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

use App\Security\Domain\Exception\LdapAuthenticationDisabledException;
use App\Security\Domain\Exception\NotAnLdapUserException;
use App\Security\Domain\Exception\OwnSessionsException;
use App\Security\Domain\Exception\SessionUserNotFoundException;
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Repository\LdapSettingsRepository;
use App\Security\Domain\Repository\SessionUserRepository;
use App\Security\Domain\Repository\UserSessionRepository;
use App\Shared\Application\Command\AsCommandHandler;

/**
 * Changes two aggregates, against ADR-0014's default of one per command: the user is flagged for synchronization,
 * and their sessions end. Both must commit or roll back together, as the legacy request did in one transaction: a
 * flag without the logout would wait for a login that does not come, a logout without the flag would read nothing
 * from the directory at the next login.
 */
#[AsCommandHandler]
final readonly class RequestLdapSynchronizationCommandHandler
{
    public function __construct(
        private LdapSettingsRepository $ldapSettings,
        private SessionUserRepository $users,
        private UserSessionRepository $sessions,
    ) {
    }

    /**
     * @throws LdapAuthenticationDisabledException
     * @throws SessionUserNotFoundException
     * @throws OwnSessionsException
     * @throws NotAnLdapUserException
     *
     * @return int the number of sessions ended
     */
    public function __invoke(RequestLdapSynchronizationCommand $command): int
    {
        // without LDAP authentication, nobody logs in through the directory: there is nothing to synchronize
        if (! $this->ldapSettings->isAuthenticationEnabled()) {
            throw new LdapAuthenticationDisabledException($command->userId);
        }

        $user = $this->users->find($command->userId);
        if (! $user instanceof SessionUser) {
            throw new SessionUserNotFoundException($command->userId);
        }

        $user->assertNotActedOnBy($command->actor);
        $user->assertLdapSynchronizable();

        $this->users->requireLdapSynchronization($command->userId);

        // the data is read at login only: the user logs in again to get it
        return $this->sessions->deleteByUser($command->userId);
    }
}
