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

namespace App\Performance\Infrastructure\Security;

use App\Performance\Domain\Security\PerformanceGraphPermissionEnum;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants the Performance graphs operations to users holding the Monitoring > Performances > Graphs menu right, which
 * CredentialTransformer turns into PerformanceGraphPermissionEnum::CanRead. The API realtime role is not enough:
 * every browser session holds it. What each user may then see is scoped by their resource ACL, in the repositories.
 *
 * @extends Voter<value-of<PerformanceGraphPermissionEnum>, mixed>
 */
final class PerformanceGraphPermissionVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return PerformanceGraphPermissionEnum::tryFrom($attribute) !== null;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof CredentialUser) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        if (! $user->credential->isPermissionGranted(new Permission($attribute))) {
            $vote?->addReason('The user has not the required permission.');

            return false;
        }

        return true;
    }
}
