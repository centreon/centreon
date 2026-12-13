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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup;

use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Security\ResourceAccessRulePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupResourceAccessRuleOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupServiceOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupServiceTemplateOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\ServiceGroupResourceBuilder;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\ServiceGroupResourceTransformer;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ResourceAccessRule;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostTemplateRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceTemplateRepository;
use Tests\App\Security\Infrastructure\Double\FakeAuthorizationChecker;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class ServiceGroupResourceBuilderTest extends TestCase
{
    private FakeServiceRepository $serviceRepository;

    private FakeHostRepository $hostRepository;

    private FakeHostTemplateRepository $hostTemplateRepository;

    private FakeServiceTemplateRepository $serviceTemplateRepository;

    private FakeResourceAccessRepository $resourceAccessRepository;

    private FakeAuthorizationChecker $authorizationChecker;

    protected function setUp(): void
    {
        $this->serviceRepository = new FakeServiceRepository();
        $this->hostRepository = new FakeHostRepository();
        $this->hostTemplateRepository = new FakeHostTemplateRepository();
        $this->serviceTemplateRepository = new FakeServiceTemplateRepository();
        $this->resourceAccessRepository = new FakeResourceAccessRepository();
        $this->authorizationChecker = new FakeAuthorizationChecker();
    }

    public function testAGroupWithoutRelationHasEmptyLists(): void
    {
        $resource = $this->builder()->build($this->serviceGroup(), TestActingUsers::unrestricted());

        self::assertSame([4, 'web-sg'], [$resource->id, $resource->name]);
        self::assertSame([], $resource->services);
        self::assertSame([], $resource->serviceTemplates);
    }

    public function testItNamesTheServicesOrderedByHostThenServiceName(): void
    {
        $this->addHost(12, 'srv-web-02');
        $this->addHost(13, 'srv-web-01');
        $this->serviceRepository->names = [340 => 'HTTP', 341 => 'Disk'];

        $resource = $this->builder()->build(
            $this->serviceGroup(services: [[12, 340], [13, 340], [13, 341]]),
            TestActingUsers::unrestricted(),
        );

        self::assertSame(
            [
                [341, 'srv-web-01 / Disk', 13, 'srv-web-01'],
                [340, 'srv-web-01 / HTTP', 13, 'srv-web-01'],
                [340, 'srv-web-02 / HTTP', 12, 'srv-web-02'],
            ],
            $this->services($resource->services),
        );
    }

    public function testARestrictedActorOnlySeesTheServicesTheirAccessGroupsGrant(): void
    {
        $this->addHost(12, 'srv-web-01');
        $this->addHost(13, 'srv-db-01');
        $this->serviceRepository->names = [340 => 'HTTP', 350 => 'MySQL'];
        $this->serviceRepository->hiddenPairs = [['hostId' => 13, 'serviceId' => 350]];

        $resource = $this->builder()->build(
            $this->serviceGroup(services: [[12, 340], [13, 350]]),
            TestActingUsers::restricted(7),
        );

        self::assertSame([[340, 'srv-web-01 / HTTP', 12, 'srv-web-01']], $this->services($resource->services));
    }

    public function testAServiceWhoseHostOrServiceHasNoNameIsLeftOut(): void
    {
        $this->addHost(12, 'srv-web-01');
        $this->serviceRepository->names = [340 => 'HTTP'];

        // host 99 and service 999 have no name
        $resource = $this->builder()->build(
            $this->serviceGroup(services: [[12, 340], [99, 340], [12, 999]]),
            TestActingUsers::unrestricted(),
        );

        self::assertSame([[340, 'srv-web-01 / HTTP', 12, 'srv-web-01']], $this->services($resource->services));
    }

    public function testItNamesTheServiceTemplatesOrderedByHostTemplateThenServiceTemplateName(): void
    {
        $this->hostTemplateRepository->hostTemplates[3] = new HostTemplate(new HostTemplateId(3), new HostTemplateName('generic-host'));
        $this->hostTemplateRepository->hostTemplates[4] = new HostTemplate(new HostTemplateId(4), new HostTemplateName('app-host'));
        $this->serviceTemplateRepository->names = [10 => 'generic-active-service', 11 => 'app-ping'];

        // host template 98 and service template 99 have no name
        $resource = $this->builder()->build(
            $this->serviceGroup(serviceTemplates: [[3, 10], [4, 10], [4, 11], [98, 10], [3, 99]]),
            TestActingUsers::restricted(7),
        );

        self::assertSame(
            [
                [4, 'app-host', 11, 'app-ping'],
                [4, 'app-host', 10, 'generic-active-service'],
                [3, 'generic-host', 10, 'generic-active-service'],
            ],
            array_map(
                static fn (ServiceGroupServiceTemplateOutput $output): array => [
                    $output->hostTemplate->id,
                    $output->hostTemplate->name,
                    $output->serviceTemplate->id,
                    $output->serviceTemplate->name,
                ],
                $resource->serviceTemplates,
            ),
        );
    }

    public function testOnPremiseTheResourceAccessRulesAreLeftOut(): void
    {
        $this->resourceAccessRepository->serviceGroupRules[4] = [$this->rule(1, 'Web team')];

        $resource = $this->builder()->build($this->serviceGroup(), TestActingUsers::unrestricted());

        self::assertNull($resource->resourceAccessRules);
    }

    public function testOnCloudAnUnrestrictedActorSeesEveryRule(): void
    {
        $this->resourceAccessRepository->serviceGroupRules[4] = [$this->rule(1, 'App team'), $this->rule(2, 'Web team')];

        $resource = $this->builder(isCloudPlatform: true)->build($this->serviceGroup(), TestActingUsers::unrestricted());

        self::assertSame([[1, 'App team'], [2, 'Web team']], $this->rules($resource->resourceAccessRules));
    }

    public function testOnCloudARestrictedActorSeesOnlyTheRulesTheyAreAMemberOf(): void
    {
        $this->resourceAccessRepository->serviceGroupRules[4] = [$this->rule(1, 'App team'), $this->rule(2, 'Web team')];
        $this->resourceAccessRepository->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId(2)]);

        $resource = $this->builder(isCloudPlatform: true)->build($this->serviceGroup(), TestActingUsers::restricted(7));

        self::assertSame([[2, 'Web team']], $this->rules($resource->resourceAccessRules));
    }

    public function testOnCloudARestrictedActorAllowedToManageTheRulesSeesEveryRule(): void
    {
        $this->resourceAccessRepository->serviceGroupRules[4] = [$this->rule(1, 'App team'), $this->rule(2, 'Web team')];
        $this->authorizationChecker->grantedAttributes = [ResourceAccessRulePermissionEnum::CanReadAndWrite->value];

        $resource = $this->builder(isCloudPlatform: true)->build($this->serviceGroup(), TestActingUsers::restricted(7));

        self::assertSame([[1, 'App team'], [2, 'Web team']], $this->rules($resource->resourceAccessRules));
    }

    public function testOnCloudAGroupWithoutRuleHasAnEmptyList(): void
    {
        $resource = $this->builder(isCloudPlatform: true)->build($this->serviceGroup(), TestActingUsers::restricted(7));

        self::assertSame([], $resource->resourceAccessRules);
    }

    private function builder(bool $isCloudPlatform = false): ServiceGroupResourceBuilder
    {
        return new ServiceGroupResourceBuilder(
            new ServiceGroupResourceTransformer(),
            $this->serviceRepository,
            $this->hostRepository,
            $this->hostTemplateRepository,
            $this->serviceTemplateRepository,
            $this->resourceAccessRepository,
            new AccessScopeResolver($this->resourceAccessRepository),
            $this->authorizationChecker,
            $isCloudPlatform,
        );
    }

    /**
     * @param list<array{int, int}> $services host id, service id
     * @param list<array{int, int}> $serviceTemplates host template id, service template id
     */
    private function serviceGroup(array $services = [], array $serviceTemplates = []): ServiceGroup
    {
        return new ServiceGroup(
            id: new ServiceGroupId(4),
            name: new ServiceGroupName('web-sg'),
            services: new Collection(
                array_map(static fn (array $pair): HostServicePair => new HostServicePair(new HostId($pair[0]), new ServiceId($pair[1])), $services),
                HostServicePair::class,
            ),
            serviceTemplates: new Collection(
                array_map(
                    static fn (array $pair): ServiceTemplatePair => new ServiceTemplatePair(new HostTemplateId($pair[0]), new ServiceTemplateId($pair[1])),
                    $serviceTemplates,
                ),
                ServiceTemplatePair::class,
            ),
        );
    }

    private function addHost(int $id, string $name): void
    {
        $this->hostRepository->seed(
            new Host(
                id: null,
                name: new HostName($name),
                alias: null,
                address: new HostAddress('127.0.0.1'),
                activated: true,
                pollerId: new PollerId(1),
                templateIds: new Collection([], HostTemplateId::class),
                hostGroupIds: new Collection([], HostGroupId::class),
            ),
            $id,
        );
    }

    private function rule(int $id, string $name): ResourceAccessRule
    {
        return new ResourceAccessRule(new AccessGroupId($id), $name);
    }

    /**
     * @param list<ServiceGroupServiceOutput> $outputs
     *
     * @return list<array{int, string, int, string}>
     */
    private function services(array $outputs): array
    {
        return array_map(
            static fn (ServiceGroupServiceOutput $output): array => [$output->id, $output->name, $output->host->id, $output->host->name],
            $outputs,
        );
    }

    /**
     * @param ?list<ServiceGroupResourceAccessRuleOutput> $outputs
     *
     * @return list<array{int, string}>
     */
    private function rules(?array $outputs): array
    {
        self::assertNotNull($outputs);

        return array_map(static fn (ServiceGroupResourceAccessRuleOutput $output): array => [$output->id, $output->name], $outputs);
    }
}
