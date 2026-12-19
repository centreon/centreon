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

/**
 * A web session of a user, read only: a user logged in from several browsers has several.
 */
final readonly class UserSession
{
    /**
     * @param int $id the session row: never the session id, which is a credential
     * @param ?string $ipAddress the address of the browser's last contact
     * @param ?\DateTimeImmutable $lastRequest when the browser last contacted the server: a legacy page load or a
     *                                         keep-alive
     * @param ?SessionPosition $position the menu page the browser was last on, recorded by a legacy page as it loads
     *                                   and by a React page through the keep-alive; null when unknown
     */
    public function __construct(
        public int $id,
        public SessionUser $user,
        public ?string $ipAddress,
        public ?\DateTimeImmutable $lastRequest,
        public ?SessionPosition $position,
    ) {
    }
}
