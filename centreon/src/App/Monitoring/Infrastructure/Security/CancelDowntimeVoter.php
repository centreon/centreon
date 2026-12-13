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

namespace App\Monitoring\Infrastructure\Security;

use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Domain\Security\DowntimeActionEnum;
use App\Monitoring\Domain\Security\DowntimePermissionEnum;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeResource;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Webmozart\Assert\Assert;

/**
 * Cancelling a downtime needs the same rights as scheduling it: the downtimes menu in read and write mode, and the
 * action right of the kind of resource it is on. Its visibility, the ACL scope, is checked when it is loaded.
 *
 * @extends Voter<value-of<DowntimeActionEnum>, DowntimeResource>
 */
final class CancelDowntimeVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return DowntimeActionEnum::tryFrom($attribute) === DowntimeActionEnum::Cancel && $subject instanceof DowntimeResource;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        Assert::isInstanceOf($subject, DowntimeResource::class);

        $user = $token->getUser();
        if (! $user instanceof CredentialUser) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        $actionRight = $subject->resourceType === MonitoredResourceTypeEnum::Host->value
            ? DowntimePermissionEnum::CanScheduleHostDowntimes
            : DowntimePermissionEnum::CanScheduleServiceDowntimes;

        foreach ([DowntimePermissionEnum::CanReadAndWrite, $actionRight] as $permission) {
            if (! $user->credential->isPermissionGranted(new Permission($permission->value))) {
                $vote?->addReason(sprintf('The user has not the "%s" permission.', $permission->value));

                return false;
            }
        }

        return true;
    }
}
