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

namespace App\Monitoring\Infrastructure\Validator;

use App\Monitoring\Domain\Repository\MonitoredResourceRepository;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Early mirror of the handler's check: every group must be visible to the user and bring at least one resource.
 * Unknown, hidden and empty groups answer alike. Only the ids of the groups holding a resource are read, not their
 * resources. A list holding an id that is not a positive integer is left to its own constraints: nothing is looked
 * up.
 */
final class AccessibleMonitoredGroupsValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Security $security,
        private readonly MonitoredResourceRepository $repository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof AccessibleMonitoredGroups) {
            throw new UnexpectedTypeException($constraint, AccessibleMonitoredGroups::class);
        }

        if (! is_array($value) || $value === []) {
            return;
        }

        // The operation's own security refuses anonymous calls before validation.
        $credentialUser = $this->security->getUser();
        if (! $credentialUser instanceof CredentialUser) {
            return;
        }

        $ids = [];
        foreach ($value as $id) {
            if (! is_int($id) || $id < 1) {
                return;
            }

            $ids[$id] = $id;
        }

        $reached = $this->repository->findGroupsWithMembers(
            $constraint->groupType,
            array_values($ids),
            $credentialUser->credential->actingUser(),
        );

        if (array_diff($ids, $reached) !== []) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
