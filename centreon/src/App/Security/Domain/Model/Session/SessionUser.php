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

namespace App\Security\Domain\Model\Session;

use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Exception\NotAnLdapUserException;
use App\Security\Domain\Exception\OwnSessionsException;

/**
 * The user a session belongs to.
 */
final readonly class SessionUser
{
    /**
     * @param bool $isAdmin a Centreon administrator (contact_admin), not a Cloud administrator
     * @param bool $isCloudAdmin the top-level administrator of a Cloud tenant, who is no Centreon administrator
     * @param bool $isEnabled whether the user may log in: a disabled user keeps the sessions they opened before
     * @param bool $isLdap whether the user logs in through an LDAP directory
     * @param ?\DateTimeImmutable $lastLdapSynchronization when the user's data was last read from the directory;
     *                                                     null when never
     */
    public function __construct(
        public UserId $id,
        public string $name,
        public bool $isAdmin,
        public bool $isCloudAdmin,
        public bool $isEnabled,
        public bool $isLdap,
        public ?\DateTimeImmutable $lastLdapSynchronization,
    ) {
    }

    /**
     * Nobody ends their own sessions from the Sessions page: it would end the very session they act from.
     *
     * @throws OwnSessionsException
     */
    public function assertNotActedOnBy(ActingUser $actor): void
    {
        if ($actor->userId->value === $this->id->value) {
            throw new OwnSessionsException($this->id);
        }
    }

    /**
     * Only a user who logs in through LDAP has data to read again from the directory.
     *
     * @throws NotAnLdapUserException
     */
    public function assertLdapSynchronizable(): void
    {
        if (! $this->isLdap) {
            throw new NotAnLdapUserException($this->id);
        }
    }
}
