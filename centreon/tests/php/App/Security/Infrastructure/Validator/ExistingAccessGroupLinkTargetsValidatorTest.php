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

use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Infrastructure\Validator\ExistingAccessGroupLinkTargets;
use App\Security\Infrastructure\Validator\ExistingAccessGroupLinkTargetsValidator;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\Security\Infrastructure\Double\FakeAccessGroupConfigurationRepository;

/**
 * @extends ConstraintValidatorTestCase<ExistingAccessGroupLinkTargetsValidator>
 */
final class ExistingAccessGroupLinkTargetsValidatorTest extends ConstraintValidatorTestCase
{
    public function testExistingIdsRaiseNoViolation(): void
    {
        $this->validator->validate([10, 11, 10], new ExistingAccessGroupLinkTargets(AccessGroupLinkTypeEnum::Contact));

        $this->assertNoViolation();
    }

    public function testNoIdRaisesNoViolation(): void
    {
        $this->validator->validate([], new ExistingAccessGroupLinkTargets(AccessGroupLinkTypeEnum::Contact));

        $this->assertNoViolation();
    }

    public function testAnUnknownIdRaisesAViolation(): void
    {
        $constraint = new ExistingAccessGroupLinkTargets(AccessGroupLinkTypeEnum::Contact);
        $this->validator->validate([10, 999], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        $repository = new FakeAccessGroupConfigurationRepository();
        $repository->targetIds = [10, 11];

        return new ExistingAccessGroupLinkTargetsValidator($repository);
    }
}
