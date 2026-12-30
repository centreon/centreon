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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Validator;

use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Infrastructure\Validator\UniqueHostCategoryName;
use App\MonitoringConfiguration\Infrastructure\Validator\UniqueHostCategoryNameValidator;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostCategoryRepository;

/**
 * @extends ConstraintValidatorTestCase<UniqueHostCategoryNameValidator>
 */
final class UniqueHostCategoryNameValidatorTest extends ConstraintValidatorTestCase
{
    private FakeHostCategoryRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new FakeHostCategoryRepository();
        $this->repository->hostCategories[3] = new HostCategory(new HostCategoryId(3), new HostCategoryName('Linux_Servers'));
        $this->repository->severityNames = ['critical'];
        parent::setUp();
    }

    public function testANameTakenOnceNormalizedRaisesAViolation(): void
    {
        $constraint = new UniqueHostCategoryName();

        $this->validator->validate('  linux servers\\', $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testANameTakenByASeverityRaisesAViolation(): void
    {
        $constraint = new UniqueHostCategoryName();

        $this->validator->validate('Critical', $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAFreeNameRaisesNoViolation(): void
    {
        $this->validator->validate('linux servers 2', new UniqueHostCategoryName());

        $this->assertNoViolation();
    }

    public function testANameOutOfTheBoundsFailsSinceTheBoundsMustRunFirst(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->validator->validate('   ', new UniqueHostCategoryName());
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new UniqueHostCategoryNameValidator($this->repository);
    }
}
