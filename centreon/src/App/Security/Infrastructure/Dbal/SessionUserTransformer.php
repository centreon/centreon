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

namespace App\Security\Infrastructure\Dbal;

use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Model\Session\SessionUser;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-type SessionUserRowTypeAlias = array{
 *     contact_id: int|string,
 *     contact_name: ?string,
 *     contact_admin: ?string,
 *     is_cloud_admin: int|string|bool,
 *     contact_activate: ?string,
 *     contact_auth_type: ?string,
 *     contact_ldap_last_sync: int|string|null,
 * }
 *
 * @implements TransformerInterface<SessionUserRowTypeAlias, SessionUser>
 */
final readonly class SessionUserTransformer implements TransformerInterface
{
    private const LDAP_AUTH_TYPE = 'ldap';

    public function transform(mixed $from): SessionUser
    {
        $lastLdapSync = (int) ($from['contact_ldap_last_sync'] ?? 0);

        return new SessionUser(
            id: new UserId((int) $from['contact_id']),
            name: $from['contact_name'] ?? '',
            isAdmin: $from['contact_admin'] === '1',
            isCloudAdmin: (bool) (int) $from['is_cloud_admin'],
            isEnabled: $from['contact_activate'] === '1',
            isLdap: $from['contact_auth_type'] === self::LDAP_AUTH_TYPE,
            // 0 is how a user never synchronized is stored
            lastLdapSynchronization: $lastLdapSync > 0 ? new \DateTimeImmutable('@' . $lastLdapSync) : null,
        );
    }
}
