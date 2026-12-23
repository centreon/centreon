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

namespace App\Security\Infrastructure\Validator;

use App\Security\Domain\Repository\ResourceAccessTargetRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Early duplicate of the check of the command handlers, which stays authoritative. To declare after IdList in an
 * Assert\Sequentially.
 */
final class ExistingResourceAccessTargetsValidator extends ConstraintValidator
{
    public function __construct(
        private readonly ResourceAccessTargetRepository $repository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof ExistingResourceAccessTargets) {
            throw new UnexpectedTypeException($constraint, ExistingResourceAccessTargets::class);
        }

        if (! is_array($value) || $value === []) {
            return;
        }

        /** @var list<int> $ids */
        $ids = array_values(array_unique($value));
        if (count($this->repository->findByIds($constraint->type, $ids)) !== count($ids)) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
