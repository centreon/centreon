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

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Webmozart\Assert\Assert;

/**
 * Early mirror of the handler's check, for a new configuration. Runs last in an Assert\Sequentially, after the bounds,
 * since AgentConfigurationName throws on a value out of them.
 */
final class UniqueAgentConfigurationNameValidator extends ConstraintValidator
{
    public function __construct(
        private readonly AgentConfigurationRepository $repository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof UniqueAgentConfigurationName) {
            throw new UnexpectedTypeException($constraint, UniqueAgentConfigurationName::class);
        }

        if (! is_string($value)) {
            return;
        }

        if ($this->repository->isNameUsed(new AgentConfigurationName($value))) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
