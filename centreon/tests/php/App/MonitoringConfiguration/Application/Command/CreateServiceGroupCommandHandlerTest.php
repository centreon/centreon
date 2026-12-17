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

namespace Tests\App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Command\CreateServiceGroupCommand;
use App\MonitoringConfiguration\Application\Command\CreateServiceGroupCommandHandler;
use App\MonitoringConfiguration\Application\Service\ResourceAccessRuleGuard;
use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupCreated;
use App\MonitoringConfiguration\Domain\Exception\MissingResourceAccessRuleException;
use App\MonitoringConfiguration\Domain\Exception\ResourceAccessRuleNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ServiceNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\ServiceTemplatePairNotFoundException;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceChoiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceGroupRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceTemplatePairChoiceRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Tests\App\Shared\Double\EventBusSpy;

final class CreateServiceGroupCommandHandlerTest extends TestCase
{
    private FakeServiceGroupRepository $repository;

    private FakeServiceChoiceRepository $serviceChoices;

    private FakeServiceTemplatePairChoiceRepository $pairChoices;

    private FakeResourceAccessRepository $resourceAccess;

    private EventBusSpy $eventBus;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->repository = new FakeServiceGroupRepository();
        $this->serviceChoices = new FakeServiceChoiceRepository();
        $this->pairChoices = new FakeServiceTemplatePairChoiceRepository();
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->eventBus = new EventBusSpy();
        $this->clock = new MockClock(new \DateTimeImmutable('2026-12-09T10:00:00+00:00'));
    }

    public function testItStoresTheGroupWithEachServiceOnItsOfferedHostAndFiresItsCreation(): void
    {
        $this->serviceChoices->choices = [new ServiceChoice(new ServiceId(10), 'HTTP', new HostId(3), 'srv-3')];
        $this->pairChoices->choices = [new ServiceTemplatePairChoice(new HostTemplateId(4), 'generic-host', new ServiceTemplateId(40), 'generic-service')];
        $this->repository->nextId = 12;
        $this->repository->pollerIdsToFlag[12] = [1, 2];
        $actor = TestActingUsers::restricted(5);

        $group = $this->handler()($this->command(
            actor: $actor,
            serviceIds: [10, 10],
            pairs: [[4, 40]],
            geoCoordinates: GeoCoordinates::fromString('48.85,2.35'),
            comment: new ServiceGroupComment('Front'),
            activated: false,
        ));

        self::assertSame([$group], $this->repository->added);
        self::assertSame(12, $group->id()->value);
        self::assertSame(['web_sg', 'Web', '48.85,2.35', 'Front', false], [
            $group->name->value, $group->alias?->value, (string) $group->geoCoordinates, $group->comment?->value, $group->isActivated,
        ]);
        self::assertSame([[3, 10]], $this->pairs($group->services));
        self::assertSame([[4, 40]], array_map(
            static fn (ServiceTemplatePair $pair): array => [$pair->hostTemplateId->value, $pair->serviceTemplateId->value],
            $group->serviceTemplates->toArray(),
        ));

        $events = $this->eventBus->getDispatchedEvents(ServiceGroupCreated::class);
        self::assertCount(1, $events);
        $event = $events[0];
        self::assertSame(12, $event->id->value);
        self::assertSame([[3, 10]], $this->pairs($event->services));
        self::assertSame([1, 2], array_map(static fn (PollerId $id): int => $id->value, $event->pollerIds->toArray()));
        self::assertSame($actor, $event->actor);
        self::assertEquals(new \DateTimeImmutable('2026-12-09T10:00:00+00:00'), $event->firedAt);
        self::assertCount(0, $event->resourceAccessRuleIds);
    }

    public function testAServiceTheSelectorDoesNotOfferToTheActorIsRefusedOnItsField(): void
    {
        $this->serviceChoices->choices = [
            new ServiceChoice(new ServiceId(10), 'HTTP', new HostId(3), 'srv-3'),
            new ServiceChoice(new ServiceId(11), 'Disk', new HostId(3), 'srv-3'),
        ];
        $this->serviceChoices->hiddenFromRestrictedActorIds = [11];

        try {
            $this->handler()($this->command(actor: TestActingUsers::restricted(5), serviceIds: [10, 11, 99]));
            self::fail('The services were accepted.');
        } catch (ServiceNotFoundException $exception) {
            self::assertSame(['serviceIds' => [11, 99]], $exception->criteria);
        }
        self::assertSame([], $this->repository->added);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(ServiceGroupCreated::class));
    }

    public function testAPairTheSelectorDoesNotOfferIsRefusedOnItsField(): void
    {
        $this->pairChoices->choices = [new ServiceTemplatePairChoice(new HostTemplateId(4), 'generic-host', new ServiceTemplateId(40), 'generic-service')];

        try {
            $this->handler()($this->command(pairs: [[4, 40], [4, 41]]));
            self::fail('The pairs were accepted.');
        } catch (ServiceTemplatePairNotFoundException $exception) {
            self::assertSame(['serviceTemplates' => [['hostTemplateId' => 4, 'serviceTemplateId' => 41]]], $exception->criteria);
        }
        self::assertSame([], $this->repository->added);
    }

    public function testATakenNameIsAConflict(): void
    {
        $this->repository->names = [7 => 'WEB_SG'];

        $this->expectException(ServiceGroupAlreadyExistsException::class);

        $this->handler()($this->command());
    }

    public function testAnUnknownServiceIsReportedBeforeATakenName(): void
    {
        $this->repository->names = [7 => 'web_sg'];

        $this->expectException(ServiceNotFoundException::class);

        $this->handler()($this->command(serviceIds: [99]));
    }

    public function testOnPremiseTheRulesAreIgnored(): void
    {
        $this->handler()($this->command(ruleIds: [99]));

        $events = $this->eventBus->getDispatchedEvents(ServiceGroupCreated::class);
        self::assertCount(1, $events);
        self::assertCount(0, $events[0]->resourceAccessRuleIds);
    }

    public function testOnCloudTheEventCarriesTheRules(): void
    {
        $this->resourceAccess->ruleIds = [20, 21];

        $this->handler(isCloudPlatform: true)($this->command(ruleIds: [21, 20]));

        $events = $this->eventBus->getDispatchedEvents(ServiceGroupCreated::class);
        self::assertCount(1, $events);
        self::assertSame([21, 20], array_map(static fn (AccessGroupId $id): int => $id->value, $events[0]->resourceAccessRuleIds->toArray()));
    }

    public function testOnCloudAnUnknownRuleIsRefusedOnItsField(): void
    {
        $this->resourceAccess->ruleIds = [20];

        try {
            $this->handler(isCloudPlatform: true)($this->command(ruleIds: [20, 99]));
            self::fail('The rules were accepted.');
        } catch (ResourceAccessRuleNotFoundException $exception) {
            self::assertSame(['resourceAccessRuleIds' => [99]], $exception->criteria);
        }
        self::assertSame([], $this->repository->added);
    }

    public function testOnCloudARestrictedActorMayGiveOnlyTheRulesTheyAreAMemberOf(): void
    {
        $this->resourceAccess->ruleIds = [20, 21];
        $this->resourceAccess->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId(20)]);

        try {
            $this->handler(isCloudPlatform: true)($this->command(actor: TestActingUsers::restricted(7), ruleIds: [20, 21]));
            self::fail('A rule the actor may not give was accepted.');
        } catch (ResourceAccessRuleNotFoundException $exception) {
            self::assertSame(['resourceAccessRuleIds' => [21]], $exception->criteria);
        }
        self::assertSame([], $this->repository->added);
    }

    public function testOnCloudAnActorWhoMayGiveEveryRuleGivesOneTheyAreNotAMemberOf(): void
    {
        $this->resourceAccess->ruleIds = [20, 21];
        $this->resourceAccess->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId(20)]);

        $this->handler(isCloudPlatform: true)($this->command(actor: TestActingUsers::restricted(7), ruleIds: [21], mayGiveEveryRule: true));

        $events = $this->eventBus->getDispatchedEvents(ServiceGroupCreated::class);
        self::assertCount(1, $events);
        self::assertSame([21], array_map(static fn (AccessGroupId $id): int => $id->value, $events[0]->resourceAccessRuleIds->toArray()));
    }

    public function testOnCloudARuleIsMandatory(): void
    {
        $this->expectException(MissingResourceAccessRuleException::class);

        $this->handler(isCloudPlatform: true)($this->command());
    }

    private function handler(bool $isCloudPlatform = false): CreateServiceGroupCommandHandler
    {
        return new CreateServiceGroupCommandHandler(
            $this->repository,
            $this->serviceChoices,
            $this->pairChoices,
            new ResourceAccessRuleGuard($this->resourceAccess, new AccessScopeResolver($this->resourceAccess)),
            $this->eventBus,
            $this->clock,
            $isCloudPlatform,
        );
    }

    /**
     * @param list<int> $serviceIds
     * @param list<array{int, int}> $pairs
     * @param list<int> $ruleIds
     */
    private function command(
        ?ActingUser $actor = null,
        array $serviceIds = [],
        array $pairs = [],
        array $ruleIds = [],
        ?GeoCoordinates $geoCoordinates = null,
        ?ServiceGroupComment $comment = null,
        bool $activated = true,
        bool $mayGiveEveryRule = false,
    ): CreateServiceGroupCommand {
        return new CreateServiceGroupCommand(
            name: ServiceGroupName::fromUserInput('web sg'),
            alias: new ServiceGroupAlias('Web'),
            actor: $actor ?? TestActingUsers::unrestricted(),
            geoCoordinates: $geoCoordinates,
            comment: $comment,
            activated: $activated,
            serviceIds: new Collection(array_map(static fn (int $id): ServiceId => new ServiceId($id), $serviceIds), ServiceId::class),
            serviceTemplates: new Collection(
                array_map(static fn (array $pair): ServiceTemplatePair => new ServiceTemplatePair(new HostTemplateId($pair[0]), new ServiceTemplateId($pair[1])), $pairs),
                ServiceTemplatePair::class,
            ),
            resourceAccessRuleIds: new Collection(array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), $ruleIds), AccessGroupId::class),
            mayGiveEveryResourceAccessRule: $mayGiveEveryRule,
        );
    }

    /**
     * @param Collection<HostServicePair> $pairs
     *
     * @return list<array{int, int}>
     */
    private function pairs(Collection $pairs): array
    {
        return array_values(array_map(static fn (HostServicePair $pair): array => [$pair->hostId->value, $pair->serviceId->value], $pairs->toArray()));
    }
}
