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

use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupServiceTemplateInput;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableServiceTemplatePairs;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableServiceTemplatePairsValidator;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceTemplatePairChoiceRepository;

/**
 * @extends ConstraintValidatorTestCase<SelectableServiceTemplatePairsValidator>
 */
final class SelectableServiceTemplatePairsValidatorTest extends ConstraintValidatorTestCase
{
    private FakeServiceTemplatePairChoiceRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new FakeServiceTemplatePairChoiceRepository();
        $this->repository->choices = [new ServiceTemplatePairChoice(new HostTemplateId(3), 'generic-host', new ServiceTemplateId(30), 'generic-service')];
        parent::setUp();
    }

    public function testAnOfferedPairRaisesNoViolation(): void
    {
        $this->validator->validate([new ServiceGroupServiceTemplateInput(3, 30)], new SelectableServiceTemplatePairs());

        $this->assertNoViolation();
    }

    public function testAPairNotOfferedRaisesAViolation(): void
    {
        $constraint = new SelectableServiceTemplatePairs();

        $this->validator->validate([new ServiceGroupServiceTemplateInput(3, 30), new ServiceGroupServiceTemplateInput(30, 3)], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAnIncompletePairIsLeftToItsOwnConstraints(): void
    {
        $this->validator->validate([new ServiceGroupServiceTemplateInput(99, 99), new ServiceGroupServiceTemplateInput(3, null)], new SelectableServiceTemplatePairs());

        $this->assertNoViolation();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new SelectableServiceTemplatePairsValidator($this->repository);
    }
}
