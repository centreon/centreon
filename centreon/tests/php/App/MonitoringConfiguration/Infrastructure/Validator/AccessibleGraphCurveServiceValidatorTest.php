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

use App\MonitoringConfiguration\Application\Service\GraphCurveServiceChecker;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\Service;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceName;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveServiceInput;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleGraphCurveService;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleGraphCurveServiceValidator;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceRepository;

/**
 * @extends ConstraintValidatorTestCase<AccessibleGraphCurveServiceValidator>
 */
final class AccessibleGraphCurveServiceValidatorTest extends ConstraintValidatorTestCase
{
    private FakeServiceRepository $services;

    private bool $isAdmin = true;

    protected function setUp(): void
    {
        $this->services = new FakeServiceRepository();
        $this->services->services[20] = new Service(new ServiceId(20), new ServiceName('ping'), new HostId(10), true, null);
        $this->services->hiddenPairs = [['hostId' => 10, 'serviceId' => 20]];
        parent::setUp();
    }

    public function testAServiceOfTheHostRaisesNoViolation(): void
    {
        $this->validator->validate(new GraphCurveServiceInput(10, 20), new AccessibleGraphCurveService());

        $this->assertNoViolation();
    }

    public function testAServiceOfAnotherHostRaisesAViolation(): void
    {
        $constraint = new AccessibleGraphCurveService();
        $this->validator->validate(new GraphCurveServiceInput(11, 20), $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAServiceHiddenFromARestrictedUserRaisesAViolation(): void
    {
        $this->isAdmin = false;
        $this->validator = $this->createValidator();
        $this->validator->initialize($this->context);

        $constraint = new AccessibleGraphCurveService();
        $this->validator->validate(new GraphCurveServiceInput(10, 20), $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testIncompleteIdsAndAGlobalCurveAreLeftToTheOtherConstraints(): void
    {
        $this->validator->validate(null, new AccessibleGraphCurveService());
        $this->validator->validate(new GraphCurveServiceInput(10, null), new AccessibleGraphCurveService());
        $this->validator->validate(new GraphCurveServiceInput(0, 20), new AccessibleGraphCurveService());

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

        return new AccessibleGraphCurveServiceValidator($security, new GraphCurveServiceChecker($this->services));
    }
}
