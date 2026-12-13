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

use App\Monitoring\Domain\Security\DowntimeActionEnum;
use App\Monitoring\Domain\Security\DowntimePermissionEnum;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\ScheduleDowntimesInput;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Webmozart\Assert\Assert;

/**
 * Scheduling needs the downtimes menu in read and write mode, plus the action right of each kind of resource the
 * downtime reaches. Hosts are reached one by one, through host groups and through pollers; services one by one,
 * through service groups, and through their host when the downtime also applies to the host's services.
 *
 * @extends Voter<value-of<DowntimeActionEnum>, ScheduleDowntimesInput>
 */
final class ScheduleDowntimesVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return DowntimeActionEnum::tryFrom($attribute) === DowntimeActionEnum::Schedule && $subject instanceof ScheduleDowntimesInput;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        Assert::isInstanceOf($subject, ScheduleDowntimesInput::class);

        $user = $token->getUser();
        if (! $user instanceof CredentialUser) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        $required = [DowntimePermissionEnum::CanReadAndWrite];
        if ($subject->hostGroupIds !== [] || $subject->pollerIds !== []) {
            $required[] = DowntimePermissionEnum::CanScheduleHostDowntimes;
        }

        if ($subject->serviceGroupIds !== [] || $subject->withServices) {
            $required[] = DowntimePermissionEnum::CanScheduleServiceDowntimes;
        }

        foreach ($subject->resources as $resource) {
            $required[] = $resource->serviceId === null
                ? DowntimePermissionEnum::CanScheduleHostDowntimes
                : DowntimePermissionEnum::CanScheduleServiceDowntimes;
        }

        foreach (array_unique($required, SORT_REGULAR) as $permission) {
            if (! $user->credential->isPermissionGranted(new Permission($permission->value))) {
                $vote?->addReason(sprintf('The user has not the "%s" permission.', $permission->value));

                return false;
            }
        }

        return true;
    }
}
