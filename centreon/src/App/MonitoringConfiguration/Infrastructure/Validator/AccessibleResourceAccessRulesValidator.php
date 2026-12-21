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

namespace App\MonitoringConfiguration\Infrastructure\Validator;

use App\MonitoringConfiguration\Application\Service\ResourceAccessRuleGuard;
use App\MonitoringConfiguration\Domain\Exception\ResourceAccessRuleNotFoundException;
use App\MonitoringConfiguration\Domain\Security\ResourceAccessRulePermissionEnum;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * The request side of {@see ResourceAccessRuleGuard::assertGiveable()}: a user allowed to manage the rules may give a
 * group to any of them, anyone else to the rules they are a member of; unknown and hidden ids answer alike. Needs a prior
 * IdList.
 */
final class AccessibleResourceAccessRulesValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Security $security,
        private readonly ResourceAccessRuleGuard $ruleGuard,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof AccessibleResourceAccessRules) {
            throw new UnexpectedTypeException($constraint, AccessibleResourceAccessRules::class);
        }

        if (! is_array($value) || $value === []) {
            return;
        }

        $credentialUser = $this->security->getUser();
        if (! $credentialUser instanceof CredentialUser) {
            return;
        }

        /** @var list<int> $requestedIds */
        $requestedIds = $value;

        try {
            $this->ruleGuard->assertGiveable(
                new Collection(array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), $requestedIds), AccessGroupId::class),
                $credentialUser->credential->actingUser(),
                $this->security->isGranted(ResourceAccessRulePermissionEnum::CanReadAndWrite->value),
            );
        } catch (ResourceAccessRuleNotFoundException) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
