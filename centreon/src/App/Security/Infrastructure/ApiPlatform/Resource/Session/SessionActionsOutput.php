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

namespace App\Security\Infrastructure\ApiPlatform\Resource\Session;

use App\Security\Domain\Security\SessionActionRefusalEnum;

/**
 * What the viewer may do to the user of the session, as the action endpoints would decide it for that user.
 */
final readonly class SessionActionsOutput
{
    /**
     * @param ?value-of<SessionActionRefusalEnum> $logOutRefusal why the logout is refused, when the refusal is
     *                                                           about that user; null otherwise
     * @param ?value-of<SessionActionRefusalEnum> $requestLdapSynchronizationRefusal why the LDAP synchronization is
     *                                                                               refused, when the refusal is about
     *                                                                               that user or LDAP; null otherwise
     */
    public function __construct(
        public bool $logOut,
        public ?string $logOutRefusal,
        public bool $requestLdapSynchronization,
        public ?string $requestLdapSynchronizationRefusal,
    ) {
    }
}
