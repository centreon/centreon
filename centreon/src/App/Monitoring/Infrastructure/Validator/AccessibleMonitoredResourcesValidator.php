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

use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Domain\Repository\MonitoredResourceRepository;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentTargetInput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeTargetInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Early mirror of the handler's check: every resource must be monitored, enabled, and visible to the user.
 * Unknown and hidden resources answer alike. A target whose ids are not positive is left to its own constraints
 * (Assert\Valid): nothing is looked up.
 */
final class AccessibleMonitoredResourcesValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Security $security,
        private readonly MonitoredResourceRepository $repository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof AccessibleMonitoredResources) {
            throw new UnexpectedTypeException($constraint, AccessibleMonitoredResources::class);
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
        foreach ($value as $target) {
            if (! $target instanceof CommentTargetInput && ! $target instanceof DowntimeTargetInput) {
                throw new UnexpectedTypeException($target, CommentTargetInput::class . '|' . DowntimeTargetInput::class);
            }

            if ($target->hostId < 1 || ($target->serviceId !== null && $target->serviceId < 1)) {
                return;
            }

            $ids[$target->hostId . ':' . $target->serviceId] = new MonitoredResourceId($target->hostId, $target->serviceId);
        }

        $found = $this->repository->findAccessible(
            new Collection(array_values($ids), MonitoredResourceId::class),
            $credentialUser->credential->actingUser(),
        );

        if (count($found) !== count($ids)) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
