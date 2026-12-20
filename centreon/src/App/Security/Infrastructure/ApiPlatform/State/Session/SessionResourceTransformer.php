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

namespace App\Security\Infrastructure\ApiPlatform\State\Session;

use App\Security\Domain\Model\Session\SessionPosition;
use App\Security\Domain\Model\Session\UserSession;
use App\Security\Domain\Security\SessionActionRefusalEnum;
use App\Security\Infrastructure\ApiPlatform\Resource\Session\SessionActionsOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\Session\SessionLdapOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\Session\SessionPositionOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\Session\SessionResource;
use App\Security\Infrastructure\ApiPlatform\Resource\Session\SessionUserOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-type SessionActionDecisionTypeAlias = array{isGranted: bool, refusal: ?SessionActionRefusalEnum}
 * @phpstan-type SessionToTransformTypeAlias = array{
 *     session: UserSession,
 *     withConnectionDetails: bool,
 *     withLdap: bool,
 *     actions: array{logOut: SessionActionDecisionTypeAlias, requestLdapSynchronization: SessionActionDecisionTypeAlias}|null,
 * }
 *
 * @implements TransformerInterface<SessionToTransformTypeAlias, SessionResource>
 */
final readonly class SessionResourceTransformer implements TransformerInterface
{
    public function transform(mixed $from): SessionResource
    {
        $session = $from['session'];
        $user = $session->user;
        $position = $from['withConnectionDetails'] ? $session->position : null;

        return new SessionResource(
            id: $session->id,
            user: new SessionUserOutput(
                id: $user->id->value,
                name: $user->name,
                isAdmin: $user->isAdmin,
                isCloudAdmin: $user->isCloudAdmin,
                isEnabled: $user->isEnabled,
            ),
            ipAddress: $from['withConnectionDetails'] ? $session->ipAddress : null,
            position: $position instanceof SessionPosition ? $this->position($position) : null,
            lastRequest: $session->lastRequest,
            ldap: $from['withLdap'] && $user->isLdap ? new SessionLdapOutput($user->lastLdapSynchronization) : null,
            actions: $from['actions'] === null ? null : new SessionActionsOutput(
                logOut: $from['actions']['logOut']['isGranted'],
                logOutRefusal: $from['actions']['logOut']['refusal']?->value,
                requestLdapSynchronization: $from['actions']['requestLdapSynchronization']['isGranted'],
                requestLdapSynchronizationRefusal: $from['actions']['requestLdapSynchronization']['refusal']?->value,
            ),
        );
    }

    private function position(SessionPosition $position): SessionPositionOutput
    {
        // the URL the menu links the page with
        return new SessionPositionOutput(
            name: $position->name,
            url: $position->reactUrl ?? '/main.php?p=' . $position->page . ($position->urlOptions ?? ''),
        );
    }
}
