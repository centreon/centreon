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

use App\MonitoringConfiguration\Application\Service\AgentConfigurationReferencesChecker;
use App\MonitoringConfiguration\Domain\Exception\AgentTokenNotFoundException;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentTokenReference;
use App\MonitoringConfiguration\Domain\Security\AgentConfigurationPermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentTokenInput;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Early mirror of the handler's check. An incomplete token is left to its own constraints.
 */
final class UsableAgentTokenValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Security $security,
        private readonly AgentConfigurationReferencesChecker $references,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof UsableAgentToken) {
            throw new UnexpectedTypeException($constraint, UsableAgentToken::class);
        }

        $credentialUser = $this->security->getUser();
        if (! $value instanceof AgentTokenInput || ! $credentialUser instanceof CredentialUser) {
            return;
        }

        if ($value->name === null || $value->name === '' || $value->creatorId === null) {
            return;
        }

        try {
            $this->references->assertTokensUsable(
                new Collection([new AgentTokenReference($value->name, new UserId($value->creatorId))], AgentTokenReference::class),
                $credentialUser->credential->actingUser(),
                $this->security->isGranted(AgentConfigurationPermissionEnum::CanUseEveryToken->value),
            );
        } catch (AgentTokenNotFoundException) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
