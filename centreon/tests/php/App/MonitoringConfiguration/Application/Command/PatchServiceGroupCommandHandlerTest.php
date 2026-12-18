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

use App\MonitoringConfiguration\Application\Command\ListChange;
use App\MonitoringConfiguration\Application\Command\PatchServiceGroupCommand;
use App\MonitoringConfiguration\Application\Command\PatchServiceGroupCommandHandler;
use App\MonitoringConfiguration\Application\Service\ResourceAccessRuleGuard;
use App\MonitoringConfiguration\Application\Service\ServiceGroupRelationsUpdater;
use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDisabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupEnabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupUpdated;
use App\MonitoringConfiguration\Domain\Exception\ResourceAccessRuleNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\ServiceNotFoundException;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ResourceAccessRule;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostTemplateRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceChoiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceGroupRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceTemplatePairChoiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceTemplateRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Tests\App\Shared\Double\EventBusSpy;

final class PatchServiceGroupCommandHandlerTest extends TestCase
{
    private FakeServiceGroupRepository $repository;

    private FakeServiceChoiceRepository $serviceChoices;

    private FakeResourceAccessRepository $resourceAccess;

    private EventBusSpy $eventBus;

    protected function setUp(): void
    {
        $this->repository = new FakeServiceGroupRepository();
        $this->serviceChoices = new FakeServiceChoiceRepository();
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->eventBus = new EventBusSpy();
        $this->repository->stored[12] = new ServiceGroup(
            id: new ServiceGroupId(12),
            name: new ServiceGroupName('web_sg'),
            alias: new ServiceGroupAlias('Web'),
            geoCoordinates: new GeoCoordinates('45.76', '4.83'),
            comment: new ServiceGroupComment('Front'),
        );
    }

    public function testAnUnknownGroupOrOneOutOfTheActorsScopeIsNotFound(): void
    {
        $this->repository->outOfRestrictedScopeIds = [12];

        foreach ([[99, TestActingUsers::unrestricted()], [12, TestActingUsers::restricted(5)]] as [$id, $actor]) {
            try {
                $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId($id), $actor, alias: new ServiceGroupAlias('x')));
                self::fail('The group was found.');
            } catch (ServiceGroupNotFoundException $exception) {
                self::assertSame(['serviceGroupIds' => [$id]], $exception->criteria);
            }
        }
        self::assertSame([], $this->repository->updated);
    }

    public function testItStoresTheChangedValuesAndFiresAnUpdateWithThePollersBeforeAndAfter(): void
    {
        $this->repository->pollerIdsToFlag[12] = [1, 2];
        $this->repository->pollerIdsToFlagAfterUpdate[12] = [2, 3];
        $actor = TestActingUsers::restricted(5);

        $this->handler()(new PatchServiceGroupCommand(
            new ServiceGroupId(12),
            $actor,
            name: ServiceGroupName::fromUserInput('db sg'),
            geoCoordinates: GeoCoordinates::fromString('48.85,2.35'),
            comment: null,
            activated: true,
        ));

        self::assertCount(1, $this->repository->updated);
        $group = $this->repository->updated[0];
        self::assertSame(['db_sg', 'Web', '48.85,2.35', null, true], [$group->name->value, $group->alias?->value, (string) $group->geoCoordinates, $group->comment, $group->isActivated]);
        $events = $this->eventBus->getDispatchedEvents(ServiceGroupUpdated::class);
        self::assertCount(1, $events);
        self::assertSame([[1, 2], [2, 3]], [$this->pollerIdValues($events[0]->previousPollerIds), $this->pollerIdValues($events[0]->pollerIds)]);
        self::assertSame($actor, $events[0]->actor);
        self::assertEquals(new \DateTimeImmutable('2026-12-09T11:00:00+00:00'), $events[0]->firedAt);
        self::assertNull($events[0]->newResourceAccessRuleIds);
        self::assertCount(0, $events[0]->resourceAccessRuleIds);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(ServiceGroupEnabled::class));
    }

    public function testAValueLeftOutStaysAsStored(): void
    {
        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), alias: new ServiceGroupAlias('Web front')));

        $group = $this->repository->updated[0];
        self::assertSame(['web_sg', 'Web front', '45.76,4.83', 'Front', true], [$group->name->value, $group->alias?->value, (string) $group->geoCoordinates, $group->comment?->value, $group->isActivated]);
    }

    public function testDisablingWithOtherChangesAlsoFlagsThePollersOfTheGroupIncludingDisabled(): void
    {
        $this->repository->pollerIdsToFlag[12] = [1];
        $this->repository->pollerIdsToFlagAfterUpdate[12] = [];
        $this->repository->pollerIdsToFlagIncludingDisabled[12] = [1, 4];

        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), alias: new ServiceGroupAlias('x'), activated: false));

        $events = $this->eventBus->getDispatchedEvents(ServiceGroupUpdated::class);
        self::assertCount(1, $events);
        self::assertFalse($events[0]->activated);
        self::assertSame([[1], [1, 4]], [$this->pollerIdValues($events[0]->previousPollerIds), $this->pollerIdValues($events[0]->pollerIds)]);
    }

    public function testTheStatusAloneEnablesTheGroupWithThePollersItNowReaches(): void
    {
        $this->repository->stored[12]->disable();
        $this->repository->pollerIdsToFlagAfterUpdate[12] = [3];

        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), activated: true));

        self::assertTrue($this->repository->updated[0]->isActivated);
        $events = $this->eventBus->getDispatchedEvents(ServiceGroupEnabled::class);
        self::assertCount(1, $events);
        self::assertSame([12, 'web_sg', [3]], [$events[0]->id->value, $events[0]->name->value, $this->pollerIdValues($events[0]->pollerIds)]);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(ServiceGroupUpdated::class));
    }

    public function testTheStatusAloneDisablesTheGroupWithThePollersItReached(): void
    {
        $this->repository->pollerIdsToFlagIncludingDisabled[12] = [4];

        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), activated: false));

        self::assertFalse($this->repository->updated[0]->isActivated);
        $events = $this->eventBus->getDispatchedEvents(ServiceGroupDisabled::class);
        self::assertCount(1, $events);
        self::assertSame([4], $this->pollerIdValues($events[0]->pollerIds));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(ServiceGroupUpdated::class));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideStatuses(): iterable
    {
        yield 'enabling an enabled group' => [true];

        yield 'disabling a disabled group' => [false];
    }

    #[DataProvider('provideStatuses')]
    public function testTheStatusAloneAlreadyStoredWritesAndFiresNothing(bool $activated): void
    {
        if (! $activated) {
            $this->repository->stored[12]->disable();
        }

        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), activated: $activated));

        self::assertSame([], $this->repository->updated);
        $this->assertNothingFired();
    }

    public function testNothingToChangeWritesAndFiresNothing(): void
    {
        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted()));

        self::assertSame([], $this->repository->updated);
        $this->assertNothingFired();
    }

    public function testANameAnotherGroupHasIsAConflictButItsOwnNameInAnotherCaseIsNot(): void
    {
        $this->repository->names = [7 => 'DB_SG'];

        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), name: new ServiceGroupName('WEB_SG')));
        self::assertSame('WEB_SG', $this->repository->updated[0]->name->value);

        $this->expectException(ServiceGroupAlreadyExistsException::class);
        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), name: new ServiceGroupName('db_sg')));
    }

    public function testAnUnknownServiceIsReportedBeforeATakenName(): void
    {
        $this->repository->names = [7 => 'db_sg'];

        $this->expectException(ServiceNotFoundException::class);

        $this->handler()(new PatchServiceGroupCommand(
            new ServiceGroupId(12),
            TestActingUsers::unrestricted(),
            name: new ServiceGroupName('db_sg'),
            serviceIds: ListChange::add([new ServiceId(99)]),
        ));
    }

    public function testTheServicesAreChangedThroughTheirOfferedHost(): void
    {
        $this->serviceChoices->choices = [new ServiceChoice(new ServiceId(10), 'HTTP', new HostId(3), 'srv-3')];

        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), serviceIds: ListChange::replace([new ServiceId(10)])));

        self::assertSame(
            [[3, 10]],
            array_values(array_map(static fn (HostServicePair $pair): array => [$pair->hostId->value, $pair->serviceId->value], $this->repository->updated[0]->services->toArray())),
        );
        self::assertCount(1, $this->eventBus->getDispatchedEvents(ServiceGroupUpdated::class));
    }

    public function testOnPremiseTheRulesAreIgnored(): void
    {
        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), resourceAccessRuleIds: ListChange::replace([])));

        self::assertSame([], $this->repository->updated);
        $this->assertNothingFired();
    }

    public function testOnPremiseTheRulesSentWithTheStatusLeaveItAlone(): void
    {
        $this->handler()(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), activated: false, resourceAccessRuleIds: ListChange::replace([])));

        self::assertCount(1, $this->eventBus->getDispatchedEvents(ServiceGroupDisabled::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(ServiceGroupUpdated::class));
    }

    public function testOnCloudTheEventCarriesTheRulesGivenAndLogsThem(): void
    {
        $this->resourceAccess->ruleIds = [20, 21];
        $this->resourceAccess->serviceGroupRuleIds[12] = [21];

        $this->handler(isCloudPlatform: true)(new PatchServiceGroupCommand(
            new ServiceGroupId(12),
            TestActingUsers::unrestricted(),
            resourceAccessRuleIds: ListChange::add([new AccessGroupId(20)]),
        ));

        $events = $this->eventBus->getDispatchedEvents(ServiceGroupUpdated::class);
        self::assertCount(1, $events);
        self::assertNotNull($events[0]->newResourceAccessRuleIds);
        self::assertSame([21, 20], $this->ruleIdValues($events[0]->newResourceAccessRuleIds));
        self::assertSame([21, 20], $this->ruleIdValues($events[0]->resourceAccessRuleIds));
    }

    public function testOnCloudAChangeWithoutRuleKeepsTheRulesAndLogsTheStoredOnes(): void
    {
        $this->resourceAccess->serviceGroupRuleIds[12] = [21, 22];

        $this->handler(isCloudPlatform: true)(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted(), alias: new ServiceGroupAlias('x')));

        $events = $this->eventBus->getDispatchedEvents(ServiceGroupUpdated::class);
        self::assertCount(1, $events);
        self::assertNull($events[0]->newResourceAccessRuleIds);
        self::assertSame([21, 22], $this->ruleIdValues($events[0]->resourceAccessRuleIds));
    }

    /**
     * @return iterable<string, array{ListChange<AccessGroupId>, string}>
     */
    public static function provideRuleChangesOfARuleTheActorMayNotGive(): iterable
    {
        yield 'replace' => [ListChange::replace([new AccessGroupId(20), new AccessGroupId(21)]), 'resourceAccessRuleIds'];

        yield 'add' => [ListChange::add([new AccessGroupId(21)]), 'resourceAccessRuleIdsToAdd'];

        yield 'remove' => [ListChange::remove([new AccessGroupId(21)]), 'resourceAccessRuleIdsToRemove'];
    }

    /**
     * @param ListChange<AccessGroupId> $change
     */
    #[DataProvider('provideRuleChangesOfARuleTheActorMayNotGive')]
    public function testOnCloudARestrictedActorMayNotTouchARuleTheyAreNotAMemberOf(ListChange $change, string $field): void
    {
        $this->resourceAccess->ruleIds = [20, 21];
        $this->resourceAccess->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId(20)]);
        $this->resourceAccess->serviceGroupRules[12] = [new ResourceAccessRule(new AccessGroupId(20), 'web'), new ResourceAccessRule(new AccessGroupId(21), 'db')];
        $this->resourceAccess->serviceGroupRuleIds[12] = [20, 21];

        try {
            $this->handler(isCloudPlatform: true)(new PatchServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::restricted(7), resourceAccessRuleIds: $change));
            self::fail('A rule the actor may not give was accepted.');
        } catch (ResourceAccessRuleNotFoundException $exception) {
            self::assertSame([$field => [21]], $exception->criteria);
        }
        self::assertSame([], $this->repository->updated);
        $this->assertNothingFired();
    }

    public function testOnCloudAnActorWhoMayGiveEveryRuleRemovesOneTheyAreNotAMemberOf(): void
    {
        $this->resourceAccess->ruleIds = [20, 21];
        $this->resourceAccess->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId(20)]);
        $this->resourceAccess->serviceGroupRules[12] = [new ResourceAccessRule(new AccessGroupId(20), 'web'), new ResourceAccessRule(new AccessGroupId(21), 'db')];
        $this->resourceAccess->serviceGroupRuleIds[12] = [20, 21];

        $this->handler(isCloudPlatform: true)(new PatchServiceGroupCommand(
            new ServiceGroupId(12),
            TestActingUsers::restricted(7),
            resourceAccessRuleIds: ListChange::remove([new AccessGroupId(21)]),
            mayGiveEveryResourceAccessRule: true,
        ));

        $events = $this->eventBus->getDispatchedEvents(ServiceGroupUpdated::class);
        self::assertCount(1, $events);
        self::assertNotNull($events[0]->newResourceAccessRuleIds);
        self::assertSame([20], $this->ruleIdValues($events[0]->newResourceAccessRuleIds));
    }

    private function assertNothingFired(): void
    {
        foreach ([ServiceGroupUpdated::class, ServiceGroupEnabled::class, ServiceGroupDisabled::class] as $eventClass) {
            self::assertTrue($this->eventBus->shouldNotHaveDispatched($eventClass), $eventClass);
        }
    }

    private function handler(bool $isCloudPlatform = false): PatchServiceGroupCommandHandler
    {
        return new PatchServiceGroupCommandHandler(
            $this->repository,
            new ServiceGroupRelationsUpdater(
                $this->serviceChoices,
                new FakeServiceTemplatePairChoiceRepository(),
                new FakeServiceRepository(),
                new FakeHostRepository(),
                new FakeHostTemplateRepository(),
                new FakeServiceTemplateRepository(),
                $this->resourceAccess,
                new AccessScopeResolver($this->resourceAccess),
            ),
            new ResourceAccessRuleGuard($this->resourceAccess, new AccessScopeResolver($this->resourceAccess)),
            $this->resourceAccess,
            $this->eventBus,
            new MockClock(new \DateTimeImmutable('2026-12-09T11:00:00+00:00')),
            $isCloudPlatform,
        );
    }

    /**
     * @param Collection<PollerId> $ids
     *
     * @return list<int>
     */
    private function pollerIdValues(Collection $ids): array
    {
        return array_values(array_map(static fn (PollerId $id): int => $id->value, $ids->toArray()));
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
