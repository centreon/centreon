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

namespace App\Security\Infrastructure\Security;

use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Security\ApiAccessPermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Gates the monitoring operations of the API, as the legacy API does: a direct call, authenticated by an API
 * token, needs the contact's "Reach API Realtime" right (an admin always has it); a call of the web interface,
 * authenticated by its session, is never refused here. A caller authenticated any other way is refused, so a
 * new authenticator cannot reach these operations before it says which kind of caller it is.
 *
 * Usage, on an operation: `security: 'is_granted("can_reach_realtime_api") and …'`.
 *
 * @extends Voter<value-of<ApiAccessPermissionEnum>, mixed>
 */
final class RealtimeApiAccessVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === ApiAccessPermissionEnum::CanReachRealtimeApi->value;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof CredentialUser) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        // checked first so that a token wearing both marks still needs the right
        if ($this->isMarked($token, TokenAuthenticator::API_TOKEN_ATTRIBUTE)) {
            if (! $user->credential->isPermissionGranted(new Permission($attribute))) {
                $vote?->addReason('The user may not reach the realtime API with a token.');

                return false;
            }

            return true;
        }

        if ($this->isMarked($token, SessionAuthenticator::SESSION_ATTRIBUTE)) {
            return true;
        }

        $vote?->addReason('The way the user authenticated is unknown.');

        return false;
    }

    private function isMarked(TokenInterface $token, string $attribute): bool
    {
        return $token->hasAttribute($attribute) && $token->getAttribute($attribute) === true;
    }
}
