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

use App\Security\Domain\Repository\MenuPageRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\MenuPageRightInput;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Early duplicate of the check of MenuAccessLinkGuard, which stays authoritative.
 */
final class ExistingMenuPagesValidator extends ConstraintValidator
{
    public function __construct(
        private readonly MenuPageRepository $repository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof ExistingMenuPages) {
            throw new UnexpectedTypeException($constraint, ExistingMenuPages::class);
        }

        if (! is_array($value) || $value === []) {
            return;
        }

        /** @var list<MenuPageRightInput> $value */
        $ids = array_values(array_unique(array_map(static fn (MenuPageRightInput $page): int => $page->id, $value)));
        if (count($this->repository->findExistingIds($ids)) !== count($ids)) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
