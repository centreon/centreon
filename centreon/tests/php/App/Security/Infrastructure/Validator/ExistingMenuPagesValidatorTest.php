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

use App\Security\Domain\Aggregate\MenuPageRightEnum;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\MenuPageRightInput;
use App\Security\Infrastructure\Validator\ExistingMenuPages;
use App\Security\Infrastructure\Validator\ExistingMenuPagesValidator;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\Security\Infrastructure\Double\FakeMenuAccessRepository;

/**
 * @extends ConstraintValidatorTestCase<ExistingMenuPagesValidator>
 */
final class ExistingMenuPagesValidatorTest extends ConstraintValidatorTestCase
{
    public function testExistingOnesRaiseNoViolation(): void
    {
        $this->validator->validate([new MenuPageRightInput(20, MenuPageRightEnum::ReadOnly)], new ExistingMenuPages());
        $this->validator->validate([], new ExistingMenuPages());

        $this->assertNoViolation();
    }

    public function testAnUnknownOneRaisesAViolation(): void
    {
        $constraint = new ExistingMenuPages();
        $this->validator->validate([new MenuPageRightInput(20, MenuPageRightEnum::ReadOnly), new MenuPageRightInput(999, MenuPageRightEnum::ReadOnly)], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new ExistingMenuPagesValidator(new FakeMenuAccessRepository(pageIds: [20]));
    }
}
