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

namespace Tests\App\Shared\Double;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ConstraintValidatorFactoryInterface;
use Symfony\Component\Validator\ConstraintValidatorInterface;

/**
 * Replaces the validators of the stubbed constraints by a {@see StubConstraintValidator}, refusing for the listed ones.
 */
final readonly class StubConstraintValidatorFactory implements ConstraintValidatorFactoryInterface
{
    private ConstraintValidatorFactory $defaultFactory;

    /**
     * @param list<class-string<Constraint>> $stubbed
     * @param list<class-string<Constraint>> $refused
     */
    public function __construct(
        private array $stubbed,
        private array $refused = [],
    ) {
        $this->defaultFactory = new ConstraintValidatorFactory();
    }

    public function getInstance(Constraint $constraint): ConstraintValidatorInterface
    {
        if (in_array($constraint::class, $this->stubbed, true)) {
            return new StubConstraintValidator(in_array($constraint::class, $this->refused, true));
        }

        return $this->defaultFactory->getInstance($constraint);
    }
}
