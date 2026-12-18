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

namespace Tests\App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Application\Command\ListChange;
use App\MonitoringConfiguration\Application\Service\ServiceGroupRelationsUpdater;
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
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Domain\Exception\MissingResourceAccessRuleException;
use App\MonitoringConfiguration\Domain\Exception\ResourceAccessRuleGrantsEveryServiceGroupException;
use App\MonitoringConfiguration\Domain\Exception\ResourceAccessRuleNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\ServiceNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\ServiceTemplatePairNotFoundException;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ResourceAccessRule;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostTemplateRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceChoiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceTemplatePairChoiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceTemplateRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class ServiceGroupRelationsUpdaterTest extends TestCase
{
    private FakeServiceChoiceRepository $serviceChoices;

    private FakeServiceTemplatePairChoiceRepository $pairChoices;

    private FakeServiceRepository $services;

    private FakeHostRepository $hosts;

    private FakeHostTemplateRepository $hostTemplates;

    private FakeServiceTemplateRepository $serviceTemplates;

    private FakeResourceAccessRepository $resourceAccess;

    protected function setUp(): void
    {
        $this->serviceChoices = new FakeServiceChoiceRepository();
        $this->pairChoices = new FakeServiceTemplatePairChoiceRepository();
        $this->services = new FakeServiceRepository();
        $this->hosts = new FakeHostRepository();
        $this->hostTemplates = new FakeHostTemplateRepository();
        $this->serviceTemplates = new FakeServiceTemplateRepository();
        $this->resourceAccess = new FakeResourceAccessRepository();

        // hosts 1 and 2 and services 10, 11, 12 have a name; host 9 and service 99 have none
        $this->addHost(1, 'srv-1');
        $this->addHost(2, 'srv-2');
        $this->services->names = [10 => 'HTTP', 11 => 'Disk', 12 => 'Load'];
    }

    public function testAReplacementKeepsTheGivenServicesItSeesAndWhatItCannotSeeAndGivesTheOthersOnTheirOfferedHost(): void
    {
        // (2, 11) is hidden from the actor, (9, 10) and (1, 99) have no name
        $this->services->hiddenPairs = [['hostId' => 2, 'serviceId' => 11]];
        $this->offerServices([10 => 1, 11 => 1, 12 => 2]);

        $result = $this->updater()->services(
            $this->group(services: [[1, 10], [2, 10], [1, 11], [2, 11], [9, 10], [1, 99]]),
            ListChange::replace([new ServiceId(10), new ServiceId(12)]),
            TestActingUsers::restricted(7),
        );

        self::assertSame([[1, 10], [2, 10], [2, 11], [9, 10], [1, 99], [2, 12]], $this->servicePairs($result));
    }

    public function testAnAdditionKeepsEveryPairAndGivesAServiceTheActorDoesNotSeeYetOnItsOfferedHost(): void
    {
        $this->services->hiddenPairs = [['hostId' => 2, 'serviceId' => 11]];
        $this->offerServices([10 => 1, 11 => 1]);

        $result = $this->updater()->services(
            $this->group(services: [[1, 10], [2, 11]]),
            ListChange::add([new ServiceId(10), new ServiceId(11)]),
            TestActingUsers::restricted(7),
        );

        self::assertSame([[1, 10], [2, 11], [1, 11]], $this->servicePairs($result));
    }

    public function testAGivenServiceTheGroupDoesNotShowAndTheSelectorDoesNotOfferIsRefusedOnItsList(): void
    {
        $this->offerServices([10 => 1, 11 => 1]);
        $this->serviceChoices->hiddenFromRestrictedActorIds = [11];
        $this->services->hiddenPairs = [['hostId' => 2, 'serviceId' => 11]];

        try {
            // 11 is in the group on a pair hidden from the actor, and hidden from them by the selector
            $this->updater()->services($this->group(services: [[2, 11]]), ListChange::add([new ServiceId(10), new ServiceId(11), new ServiceId(13)]), TestActingUsers::restricted(7));
            self::fail('The services were accepted.');
        } catch (ServiceNotFoundException $exception) {
            self::assertSame(['serviceIdsToAdd' => [11, 13]], $exception->criteria);
            self::assertSame('One or more services do not exist.', $exception->getMessage());
        }
    }

    public function testAServiceTheGroupShowsIsKeptWhenGivenAgainThoughTheSelectorNoLongerOffersIt(): void
    {
        // 11 lost its host link: the selector no longer offers it
        $this->offerServices([10 => 1]);
        $group = $this->group(services: [[1, 11], [2, 11]]);
        $actor = TestActingUsers::restricted(7);

        self::assertSame([[1, 11], [2, 11], [1, 10]], $this->servicePairs($this->updater()->services($group, ListChange::replace([new ServiceId(11), new ServiceId(10)]), $actor)));
        self::assertSame([[1, 11], [2, 11]], $this->servicePairs($this->updater()->services($group, ListChange::add([new ServiceId(11)]), $actor)));
        self::assertSame([11], $this->updater()->shownServiceIds($group, $actor));
    }

    public function testARemovalTakesEveryPairTheActorSeesAServiceOnAndKeepsTheOthers(): void
    {
        $this->services->hiddenPairs = [['hostId' => 2, 'serviceId' => 11]];

        $result = $this->updater()->services(
            $this->group(services: [[1, 10], [1, 11], [2, 11], [2, 12]]),
            ListChange::remove([new ServiceId(11)]),
            TestActingUsers::restricted(7),
        );

        self::assertSame([[1, 10], [2, 11], [2, 12]], $this->servicePairs($result));
    }

    public function testRemovingAServiceTheActorDoesNotSeeInTheGroupIsRefused(): void
    {
        $this->services->hiddenPairs = [['hostId' => 2, 'serviceId' => 11]];

        try {
            // 11 is hidden, 99 has no name, 12 is not in the group
            $this->updater()->services(
                $this->group(services: [[1, 10], [2, 11], [1, 99]]),
                ListChange::remove([new ServiceId(10), new ServiceId(11), new ServiceId(99), new ServiceId(12)]),
                TestActingUsers::restricted(7),
            );
            self::fail('The removal was accepted.');
        } catch (ServiceNotFoundException $exception) {
            self::assertSame(['serviceIdsToRemove' => [11, 99, 12]], $exception->criteria);
            self::assertSame('One or more services are not in the service group.', $exception->getMessage());
        }
    }

    public function testAReplacementOfPairsKeepsANamelessOneAndAcceptsALinkedOneNoLongerOffered(): void
    {
        $this->nameTemplates();
        $this->offerPairs([[3, 31]]);

        // (3, 30) is linked but no longer offered, (8, 30) has a nameless host template
        $result = $this->updater()->serviceTemplates(
            $this->group(serviceTemplates: [[3, 30], [8, 30], [4, 40]]),
            ListChange::replace([$this->pair(3, 30), $this->pair(3, 31)]),
        );

        self::assertSame([[3, 30], [3, 31], [8, 30]], $this->templatePairs($result));
    }

    public function testANewPairTheSelectorDoesNotOfferIsRefusedOnItsList(): void
    {
        $this->nameTemplates();
        $this->offerPairs([[3, 31]]);

        try {
            $this->updater()->serviceTemplates($this->group(serviceTemplates: [[3, 30]]), ListChange::add([$this->pair(3, 30), $this->pair(3, 31), $this->pair(4, 40)]));
            self::fail('The pairs were accepted.');
        } catch (ServiceTemplatePairNotFoundException $exception) {
            self::assertSame(['serviceTemplatesToAdd' => [['hostTemplateId' => 4, 'serviceTemplateId' => 40]]], $exception->criteria);
            self::assertSame('One or more service templates are not linked to their host template.', $exception->getMessage());
        }
    }

    public function testAnAdditionAndARemovalOfPairs(): void
    {
        $this->nameTemplates();
        $this->offerPairs([[3, 31]]);
        $group = $this->group(serviceTemplates: [[3, 30], [4, 40]]);

        self::assertSame([[3, 30], [4, 40], [3, 31]], $this->templatePairs($this->updater()->serviceTemplates($group, ListChange::add([$this->pair(3, 31), $this->pair(3, 30)]))));
        self::assertSame([[4, 40]], $this->templatePairs($this->updater()->serviceTemplates($group, ListChange::remove([$this->pair(3, 30)]))));
    }

    public function testRemovingAPairTheGroupDoesNotShowIsRefused(): void
    {
        $this->nameTemplates();

        try {
            $this->updater()->serviceTemplates($this->group(serviceTemplates: [[3, 30], [8, 30]]), ListChange::remove([$this->pair(8, 30), $this->pair(3, 31)]));
            self::fail('The removal was accepted.');
        } catch (ServiceTemplatePairNotFoundException $exception) {
            self::assertSame(
                ['serviceTemplatesToRemove' => [['hostTemplateId' => 8, 'serviceTemplateId' => 30], ['hostTemplateId' => 3, 'serviceTemplateId' => 31]]],
                $exception->criteria,
            );
            self::assertSame('One or more service templates are not in the service group.', $exception->getMessage());
        }
    }

    public function testAReplacementOfRulesKeepsTheRulesTheActorCannotSeeAndTheNamelessOnes(): void
    {
        // 20 and 21 are named, 22 has no name; the actor is a member of 20 only
        $this->seedRules();
        $this->resourceAccess->ruleIds = [20, 21, 22, 30];
        $this->resourceAccess->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId(20)]);

        $result = $this->updater()->resourceAccessRuleIds(new ServiceGroupId(4), ListChange::replace([new AccessGroupId(30)]), TestActingUsers::restricted(7), mayGiveEveryRule: false);

        self::assertSame([30, 21, 22], $this->ruleIdValues($result));
    }

    public function testAnActorManagingEveryRuleReplacesEveryNamedRule(): void
    {
        $this->seedRules();
        $this->resourceAccess->ruleIds = [20, 21, 22, 30];
        $this->resourceAccess->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, []);

        $result = $this->updater()->resourceAccessRuleIds(new ServiceGroupId(4), ListChange::replace([new AccessGroupId(30)]), TestActingUsers::restricted(7), mayGiveEveryRule: true);

        self::assertSame([30, 22], $this->ruleIdValues($result));
    }

    public function testRulesAreAddedAndRemoved(): void
    {
        $this->seedRules();
        $this->resourceAccess->ruleIds = [20, 21, 22, 30];
        $actor = TestActingUsers::unrestricted();

        self::assertSame([20, 21, 22, 30], $this->ruleIdValues($this->updater()->resourceAccessRuleIds(new ServiceGroupId(4), ListChange::add([new AccessGroupId(30), new AccessGroupId(20)]), $actor, false)));
        self::assertSame([20, 22], $this->ruleIdValues($this->updater()->resourceAccessRuleIds(new ServiceGroupId(4), ListChange::remove([new AccessGroupId(21)]), $actor, false)));
    }

    public function testRemovingARuleTheGroupDoesNotShowIsRefused(): void
    {
        $this->seedRules();
        $actor = TestActingUsers::unrestricted();

        try {
            $this->updater()->resourceAccessRuleIds(new ServiceGroupId(4), ListChange::remove([new AccessGroupId(22), new AccessGroupId(30)]), $actor, false);
            self::fail('The removal was accepted.');
        } catch (ResourceAccessRuleNotFoundException $exception) {
            self::assertSame(['resourceAccessRuleIdsToRemove' => [22, 30]], $exception->criteria);
            self::assertSame('One or more resource access rules are not in the service group.', $exception->getMessage());
        }
    }

    public function testARuleGrantingAllServiceGroupsCannotBeRemoved(): void
    {
        $this->seedRules();
        $this->resourceAccess->ruleIdsGrantingAllServiceGroups = [21];

        try {
            $this->updater()->resourceAccessRuleIds(new ServiceGroupId(4), ListChange::remove([new AccessGroupId(21), new AccessGroupId(20)]), TestActingUsers::unrestricted(), false);
            self::fail('The removal was accepted.');
        } catch (ResourceAccessRuleGrantsEveryServiceGroupException $exception) {
            self::assertSame(['resourceAccessRuleIdsToRemove' => [21]], $exception->criteria);
        }
    }

    public function testAReplacementCannotLeaveOutAVisibleRuleGrantingAllServiceGroups(): void
    {
        $this->seedRules();
        $this->resourceAccess->ruleIds = [20, 21, 22, 30];
        $this->resourceAccess->ruleIdsGrantingAllServiceGroups = [21];

        try {
            $this->updater()->resourceAccessRuleIds(new ServiceGroupId(4), ListChange::replace([new AccessGroupId(30)]), TestActingUsers::unrestricted(), mayGiveEveryRule: true);
            self::fail('The replacement was accepted.');
        } catch (ResourceAccessRuleGrantsEveryServiceGroupException $exception) {
            self::assertSame(['resourceAccessRuleIds' => [21]], $exception->criteria);
        }
    }

    public function testAReplacementKeepingTheRulesGrantingAllServiceGroupsOrNotSeeingThemIsAccepted(): void
    {
        // 21 grants all service groups; the restricted actor is a member of 20 only
        $this->seedRules();
        $this->resourceAccess->ruleIds = [20, 21, 22, 30];
        $this->resourceAccess->ruleIdsGrantingAllServiceGroups = [21];
        $this->resourceAccess->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId(20)]);

        $kept = $this->updater()->resourceAccessRuleIds(new ServiceGroupId(4), ListChange::replace([new AccessGroupId(30), new AccessGroupId(21)]), TestActingUsers::unrestricted(), mayGiveEveryRule: true);
        $hidden = $this->updater()->resourceAccessRuleIds(new ServiceGroupId(4), ListChange::replace([new AccessGroupId(30)]), TestActingUsers::restricted(7), mayGiveEveryRule: false);

        self::assertSame([30, 21, 22], $this->ruleIdValues($kept));
        self::assertSame([30, 21, 22], $this->ruleIdValues($hidden));
    }

    public function testTheLastRuleCannotGo(): void
    {
        $this->resourceAccess->serviceGroupRules[4] = [new ResourceAccessRule(new AccessGroupId(20), 'web')];
        $this->resourceAccess->serviceGroupRuleIds[4] = [20];

        try {
            $this->updater()->resourceAccessRuleIds(new ServiceGroupId(4), ListChange::remove([new AccessGroupId(20)]), TestActingUsers::unrestricted(), false);
            self::fail('The last rule was removed.');
        } catch (MissingResourceAccessRuleException $exception) {
            self::assertSame(['resourceAccessRuleIdsToRemove' => []], $exception->criteria);
        }
    }

    private function updater(): ServiceGroupRelationsUpdater
    {
        return new ServiceGroupRelationsUpdater(
            $this->serviceChoices,
            $this->pairChoices,
            $this->services,
            $this->hosts,
            $this->hostTemplates,
            $this->serviceTemplates,
            $this->resourceAccess,
            new AccessScopeResolver($this->resourceAccess),
        );
    }

    /**
     * @param list<array{int, int}> $services
     * @param list<array{int, int}> $serviceTemplates
     */
    private function group(array $services = [], array $serviceTemplates = []): ServiceGroup
    {
        return new ServiceGroup(
            id: new ServiceGroupId(4),
            name: new ServiceGroupName('web'),
            services: new Collection(
                array_map(static fn (array $pair): HostServicePair => new HostServicePair(new HostId($pair[0]), new ServiceId($pair[1])), $services),
                HostServicePair::class,
            ),
            serviceTemplates: new Collection(
                array_map(fn (array $pair): ServiceTemplatePair => $this->pair($pair[0], $pair[1]), $serviceTemplates),
                ServiceTemplatePair::class,
            ),
        );
    }

    private function pair(int $hostTemplateId, int $serviceTemplateId): ServiceTemplatePair
    {
        return new ServiceTemplatePair(new HostTemplateId($hostTemplateId), new ServiceTemplateId($serviceTemplateId));
    }

    /**
     * @param array<int, int> $hostIdByServiceId
     */
    private function offerServices(array $hostIdByServiceId): void
    {
        foreach ($hostIdByServiceId as $serviceId => $hostId) {
            $this->serviceChoices->choices[] = new ServiceChoice(new ServiceId($serviceId), 'service', new HostId($hostId), 'host');
        }
    }

    /**
     * @param list<array{int, int}> $pairs
     */
    private function offerPairs(array $pairs): void
    {
        foreach ($pairs as [$hostTemplateId, $serviceTemplateId]) {
            $this->pairChoices->choices[] = new ServiceTemplatePairChoice(new HostTemplateId($hostTemplateId), 'host', new ServiceTemplateId($serviceTemplateId), 'service');
        }
    }

    /**
     * Host templates 3 and 4 and service templates 30, 31 and 40 have a name; host template 8 has none.
     */
    private function nameTemplates(): void
    {
        $this->hostTemplates->hostTemplates[3] = new HostTemplate(new HostTemplateId(3), new HostTemplateName('generic-host'));
        $this->hostTemplates->hostTemplates[4] = new HostTemplate(new HostTemplateId(4), new HostTemplateName('app-host'));
        $this->serviceTemplates->names = [30 => 'generic-service', 31 => 'ping', 40 => 'app'];
    }

    /**
     * Rules 20 and 21 have a name, 22 has none.
     */
    private function seedRules(): void
    {
        $this->resourceAccess->serviceGroupRules[4] = [new ResourceAccessRule(new AccessGroupId(20), 'web'), new ResourceAccessRule(new AccessGroupId(21), 'db')];
        $this->resourceAccess->serviceGroupRuleIds[4] = [20, 21, 22];
    }

    private function addHost(int $id, string $name): void
    {
        $this->hosts->seed(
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

    /**
     * @param Collection<HostServicePair> $pairs
     *
     * @return list<array{int, int}>
     */
    private function servicePairs(Collection $pairs): array
    {
        return array_values(array_map(static fn (HostServicePair $pair): array => [$pair->hostId->value, $pair->serviceId->value], $pairs->toArray()));
    }

    /**
     * @param Collection<ServiceTemplatePair> $pairs
     *
     * @return list<array{int, int}>
     */
    private function templatePairs(Collection $pairs): array
    {
        return array_values(array_map(static fn (ServiceTemplatePair $pair): array => [$pair->hostTemplateId->value, $pair->serviceTemplateId->value], $pairs->toArray()));
    }

    /**
     * @param Collection<AccessGroupId> $ids
     *
     * @return list<int>
     */
    private function ruleIdValues(Collection $ids): array
    {
        return array_values(array_map(static fn (AccessGroupId $id): int => $id->value, $ids->toArray()));
    }
}
