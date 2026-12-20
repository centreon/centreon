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

namespace App\Security\Domain\Repository;

use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Model\Session\UserSession;
use App\Shared\Domain\Collection;

interface UserSessionRepository
{
    /**
     * Every session of an existing user, by user name, administrators after the other users of that name.
     *
     * @return Collection<UserSession>
     */
    public function findAll(): Collection;

    /**
     * Ends every session of the user: none of them authenticates a request any more.
     *
     * @return int the number of sessions ended
     */
    public function deleteByUser(UserId $userId): int;
}
