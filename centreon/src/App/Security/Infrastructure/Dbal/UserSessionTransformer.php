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

use App\Security\Domain\Model\Session\SessionPosition;
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Model\Session\UserSession;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-import-type SessionUserRowTypeAlias from SessionUserTransformer
 *
 * @phpstan-type UserSessionRowTypeAlias = array{
 *     id: int|string,
 *     ip_address: ?string,
 *     last_reload: int|string|null,
 *     topology_page: int|string|null,
 *     topology_name: ?string,
 *     topology_url: ?string,
 *     topology_url_opt: ?string,
 *     is_react: ?string,
 *     contact_id: int|string,
 *     contact_name: ?string,
 *     contact_admin: ?string,
 *     is_cloud_admin: int|string|bool,
 *     contact_activate: ?string,
 *     contact_auth_type: ?string,
 *     contact_ldap_last_sync: int|string|null,
 * }
 *
 * @implements TransformerInterface<UserSessionRowTypeAlias, UserSession>
 */
final readonly class UserSessionTransformer implements TransformerInterface
{
    /**
     * @param TransformerInterface<SessionUserRowTypeAlias, SessionUser> $userTransformer
     */
    public function __construct(
        #[Autowire(service: SessionUserTransformer::class)]
        private TransformerInterface $userTransformer,
    ) {
    }

    public function transform(mixed $from): UserSession
    {
        return new UserSession(
            id: (int) $from['id'],
            user: $this->userTransformer->transform($from),
            ipAddress: $from['ip_address'],
            lastRequest: $from['last_reload'] !== null ? new \DateTimeImmutable('@' . (int) $from['last_reload']) : null,
            position: $this->position($from),
        );
    }

    /**
     * @param UserSessionRowTypeAlias $from
     */
    private function position(array $from): ?SessionPosition
    {
        // the page was never recorded, or no menu entry has it any more
        if ($from['topology_page'] === null || $from['topology_name'] === null) {
            return null;
        }

        return new SessionPosition(
            page: (int) $from['topology_page'],
            name: $from['topology_name'],
            urlOptions: $from['topology_url_opt'],
            reactUrl: $from['is_react'] === '1' ? $from['topology_url'] : null,
        );
    }
}
