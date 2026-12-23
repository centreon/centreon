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

namespace Tests\App\Security\Infrastructure\Validator;

use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Infrastructure\Validator\ExistingResourceAccessTargets;
use App\Security\Infrastructure\Validator\ExistingResourceAccessTargetsValidator;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessTargetRepository;

/**
 * @extends ConstraintValidatorTestCase<ExistingResourceAccessTargetsValidator>
 */
final class ExistingResourceAccessTargetsValidatorTest extends ConstraintValidatorTestCase
{
    public function testExistingOnesRaiseNoViolation(): void
    {
        $this->validator->validate([10, 11, 10], new ExistingResourceAccessTargets(ResourceAccessTargetTypeEnum::Host));
        $this->validator->validate([], new ExistingResourceAccessTargets(ResourceAccessTargetTypeEnum::Host));

        $this->assertNoViolation();
    }

    public function testAnUnknownOneRaisesAViolation(): void
    {
        $constraint = new ExistingResourceAccessTargets(ResourceAccessTargetTypeEnum::Host);
        $this->validator->validate([10, 999], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new ExistingResourceAccessTargetsValidator(new FakeResourceAccessTargetRepository([10, 11]));
    }
}
