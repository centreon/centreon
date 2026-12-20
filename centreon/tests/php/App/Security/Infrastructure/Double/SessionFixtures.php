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

namespace Tests\App\Security\Infrastructure\Double;

use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Model\Session\UserSession;

final class SessionFixtures
{
    public static function user(int $id, bool $isLdap = false, bool $isAdmin = false, bool $isCloudAdmin = false): SessionUser
    {
        return new SessionUser(
            id: new UserId($id),
            name: "user-{$id}",
            isAdmin: $isAdmin,
            isCloudAdmin: $isCloudAdmin,
            isEnabled: true,
            isLdap: $isLdap,
            lastLdapSynchronization: null,
        );
    }

    public static function session(int $id, SessionUser $user): UserSession
    {
        return new UserSession(
            id: $id,
            user: $user,
            ipAddress: '10.0.0.' . $id,
            lastRequest: new \DateTimeImmutable('@1700000000'),
            position: null,
        );
    }
}
