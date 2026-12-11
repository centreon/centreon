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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableServices;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableServicesValidator;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceChoiceRepository;

/**
 * @extends ConstraintValidatorTestCase<SelectableServicesValidator>
 */
final class SelectableServicesValidatorTest extends ConstraintValidatorTestCase
{
    private FakeServiceChoiceRepository $repository;

    private bool $isAdmin = true;

    protected function setUp(): void
    {
        $this->repository = new FakeServiceChoiceRepository();
        $this->repository->choices = [
            new ServiceChoice(new ServiceId(10), 'HTTP', new HostId(1), 'srv'),
            new ServiceChoice(new ServiceId(11), 'Disk', new HostId(1), 'srv'),
        ];
        $this->repository->hiddenFromRestrictedActorIds = [11];
        parent::setUp();
    }

    public function testOfferedServicesRaiseNoViolation(): void
    {
        $this->validator->validate([10, 11, 10], new SelectableServices());

        $this->assertNoViolation();
    }

    public function testAServiceNotOfferedRaisesAViolation(): void
    {
        $constraint = new SelectableServices();

        $this->validator->validate([10, 99], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAServiceHiddenFromARestrictedActorRaisesAViolation(): void
    {
        $this->isAdmin = false;
        $this->validator = $this->createValidator();
        $this->validator->initialize($this->context);

        $constraint = new SelectableServices();

        $this->validator->validate([10, 11], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testNoServiceRaisesNoViolation(): void
    {
        $this->validator->validate([], new SelectableServices());

        $this->assertNoViolation();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        $credential = new Credential(new CredentialIdentifier('user'), new UserId(7), active: true);
        if ($this->isAdmin) {
            $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));
        }
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new CredentialUser($credential));

        return new SelectableServicesValidator($security, $this->repository);
    }
}
