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

use App\MonitoringConfiguration\Application\Service\ServiceGroupRelationsUpdater;
use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableOrShownServices;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableOrShownServicesValidator;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostTemplateRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceChoiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceGroupRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceTemplatePairChoiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceTemplateRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;

/**
 * @extends ConstraintValidatorTestCase<SelectableOrShownServicesValidator>
 */
final class SelectableOrShownServicesValidatorTest extends ConstraintValidatorTestCase
{
    private RequestStack $requestStack;

    protected function setUp(): void
    {
        $this->requestStack = new RequestStack();
        parent::setUp();
    }

    public function testAServiceTheRouteGroupShowsRaisesNoViolationEvenWhenNoLongerOffered(): void
    {
        $this->pushRequestFor('4');

        // 20 is in group 4 on host 1 and no longer offered; 10 is offered
        $this->validator->validate([20, 10], new SelectableOrShownServices());

        $this->assertNoViolation();
    }

    public function testAServiceNeitherShownNorOfferedRaisesAViolation(): void
    {
        $this->pushRequestFor('4');
        $constraint = new SelectableOrShownServices();

        $this->validator->validate([20, 99], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testWithoutARouteGroupOnlyTheOfferedServicesPass(): void
    {
        $constraint = new SelectableOrShownServices();

        $this->validator->validate([20], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        $credential = new Credential(new CredentialIdentifier('user'), new UserId(7), active: true);
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new CredentialUser($credential));

        $serviceChoices = new FakeServiceChoiceRepository();
        $serviceChoices->choices = [new ServiceChoice(new ServiceId(10), 'HTTP', new HostId(1), 'srv')];

        $serviceGroups = new FakeServiceGroupRepository();
        $serviceGroups->stored[4] = new ServiceGroup(
            id: new ServiceGroupId(4),
            name: new ServiceGroupName('web'),
            services: new Collection([new HostServicePair(new HostId(1), new ServiceId(20))], HostServicePair::class),
        );
        $services = new FakeServiceRepository();
        $services->names = [10 => 'HTTP', 20 => 'Disk'];

        $hosts = new FakeHostRepository();
        $hosts->seed(
            new Host(
                id: null,
                name: new HostName('srv'),
                alias: null,
                address: new HostAddress('127.0.0.1'),
                activated: true,
                pollerId: new PollerId(1),
                templateIds: new Collection([], HostTemplateId::class),
                hostGroupIds: new Collection([], HostGroupId::class),
            ),
            1,
        );
        $resourceAccess = new FakeResourceAccessRepository();
        $relations = new ServiceGroupRelationsUpdater(
            $serviceChoices,
            new FakeServiceTemplatePairChoiceRepository(),
            $services,
            $hosts,
            new FakeHostTemplateRepository(),
            new FakeServiceTemplateRepository(),
            $resourceAccess,
            new AccessScopeResolver($resourceAccess),
        );

        return new SelectableOrShownServicesValidator($security, $this->requestStack, $serviceGroups, $relations, $serviceChoices);
    }

    private function pushRequestFor(string $routeId): void
    {
        $request = new Request();
        $request->attributes->set('id', $routeId);

        $this->requestStack->push($request);
    }
}
