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

use App\Security\Domain\Security\SessionActionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Only administrators act on the sessions, as on the legacy page: no menu access right grants it. From the web
 * interface only: an API token never does.
 *
 * @extends Voter<value-of<SessionActionEnum>, mixed>
 */
final class SessionActionVoter extends Voter
{
    public function __construct(
        private readonly WebSessionRequest $webSessionRequest,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return SessionActionEnum::tryFrom($attribute) !== null;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof CredentialUser) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        if (! $this->webSessionRequest->isCurrent()) {
            $vote?->addReason('The sessions are reserved to the web interface.');

            return false;
        }

        if (! $user->credential->isSuperAdmin()) {
            $vote?->addReason('The user is not an administrator.');

            return false;
        }

        return true;
    }
}
