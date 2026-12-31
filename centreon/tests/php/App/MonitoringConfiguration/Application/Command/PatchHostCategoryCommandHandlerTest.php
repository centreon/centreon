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
use App\MonitoringConfiguration\Application\Command\PatchHostCategoryCommand;
use App\MonitoringConfiguration\Application\Command\PatchHostCategoryCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Event\HostCategoryDisabled;
use App\MonitoringConfiguration\Domain\Event\HostCategoryEnabled;
use App\MonitoringConfiguration\Domain\Event\HostCategoryUpdated;
use App\MonitoringConfiguration\Domain\Exception\HostCategoryAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\HostCategoryNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\HostNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\HostTemplateNotFoundException;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostCategoryRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostTemplateRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Tests\App\Shared\Double\EventBusSpy;

final class PatchHostCategoryCommandHandlerTest extends TestCase
{
    private FakeHostCategoryRepository $repository;

    private FakeHostRepository $hostRepository;

    private FakeHostTemplateRepository $hostTemplateRepository;

    private FakeResourceAccessRepository $resourceAccess;

    private EventBusSpy $eventBus;

    protected function setUp(): void
    {
        $this->repository = new FakeHostCategoryRepository();
        $this->hostRepository = new FakeHostRepository();
        $this->hostTemplateRepository = new FakeHostTemplateRepository();
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->eventBus = new EventBusSpy();

        foreach ([3, 4, 8] as $hostId) {
            $this->hostRepository->hosts[$hostId] = $this->host("srv-{$hostId}");
        }
        foreach ([7, 9] as $templateId) {
            $this->hostTemplateRepository->hostTemplates[$templateId] = new HostTemplate(new HostTemplateId($templateId), new HostTemplateName("tpl-{$templateId}"));
        }
        $this->repository->hostCategories[12] = new HostCategory(
            id: new HostCategoryId(12),
            name: new HostCategoryName('linux'),
            alias: new HostCategoryAlias('Linux servers'),
            comment: new HostCategoryComment('Front'),
            hostIds: new Collection([new HostId(3), new HostId(8)], HostId::class),
            hostTemplateIds: new Collection([new HostTemplateId(7)], HostTemplateId::class),
        );
        // Host 8 is linked, but out of the restricted actor's scope.
        $this->resourceAccess->accessibleHostIds = new Collection([new HostId(3), new HostId(4)], HostId::class);
    }

    public function testItStoresTheNewDetailsAndFiresAnUpdate(): void
    {
        $category = $this->handler()(new PatchHostCategoryCommand(
            id: new HostCategoryId(12),
            actor: TestActingUsers::restricted(5),
            name: new HostCategoryName('windows'),
            alias: new HostCategoryAlias('Windows servers'),
            comment: null,
            activated: false,
        ));

        self::assertSame([$category], $this->repository->updated);
        self::assertSame([], $this->repository->activationUpdates);
        self::assertSame(['windows', 'Windows servers', null, false], [
            $category->name->value, $category->alias?->value, $category->comment, $category->isActivated,
        ]);
        self::assertSame([3, 8], $this->hostIdValues($category));
        self::assertSame([7], $this->hostTemplateIdValues($category));

        $events = $this->eventBus->getDispatchedEvents(HostCategoryUpdated::class);
        self::assertCount(1, $events);
        self::assertSame($category, $events[0]->aggregate);
        self::assertSame(5, $events[0]->creatorId);
        self::assertEquals(new \DateTimeImmutable('2026-12-31T10:00:00+00:00'), $events[0]->firedAt);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostCategoryDisabled::class));
    }

    public function testAnActivationAloneIsStoredAndFiredOnItsOwn(): void
    {
        $disabled = $this->handler()(new PatchHostCategoryCommand(new HostCategoryId(12), TestActingUsers::restricted(5), activated: false));

        self::assertSame([12 => false], $this->repository->activationUpdates);
        $events = $this->eventBus->getDispatchedEvents(HostCategoryDisabled::class);
        self::assertCount(1, $events);
        self::assertSame($disabled, $events[0]->aggregate);
        self::assertFalse($events[0]->aggregate->isActivated);
        self::assertSame(5, $events[0]->creatorId);

        $enabled = $this->handler()(new PatchHostCategoryCommand(new HostCategoryId(12), TestActingUsers::restricted(5), activated: true));

        self::assertSame([12 => true], $this->repository->activationUpdates);
        $events = $this->eventBus->getDispatchedEvents(HostCategoryEnabled::class);
        self::assertCount(1, $events);
        self::assertSame($enabled, $events[0]->aggregate);
        self::assertSame(5, $events[0]->creatorId);
        self::assertSame([], $this->repository->updated);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostCategoryUpdated::class));
    }

    public function testAPatchThatChangesNothingStoresAndFiresNothing(): void
    {
        $this->handler()(new PatchHostCategoryCommand(
            id: new HostCategoryId(12),
            actor: TestActingUsers::restricted(5),
            name: new HostCategoryName('linux'),
            activated: true,
            hostIds: ListChange::replace([new HostId(3)]),
            hostTemplateIds: ListChange::replace([new HostTemplateId(7)]),
        ));

        $this->assertNothingWasStored();
    }

    public function testAReplacementKeepsTheHostsTheActorCannotSee(): void
    {
        $category = $this->handler()(new PatchHostCategoryCommand(
            id: new HostCategoryId(12),
            actor: TestActingUsers::restricted(5),
            hostIds: ListChange::replace([new HostId(4)]),
            hostTemplateIds: ListChange::replace([new HostTemplateId(9)]),
        ));

        self::assertSame([4, 8], $this->hostIdValues($category));
        self::assertSame([9], $this->hostTemplateIdValues($category));
        self::assertSame([$category], $this->repository->updated);
    }

    public function testARemovalLeavesTheHostsTheActorCannotSee(): void
    {
        $category = $this->handler()(new PatchHostCategoryCommand(
            id: new HostCategoryId(12),
            actor: TestActingUsers::restricted(5),
            hostIds: ListChange::remove([new HostId(3), new HostId(8)]),
            hostTemplateIds: ListChange::remove([new HostTemplateId(7)]),
        ));

        self::assertSame([8], $this->hostIdValues($category));
        self::assertSame([], $this->hostTemplateIdValues($category));
    }

    public function testAnAdditionGoesAfterTheCurrentLinks(): void
    {
        $category = $this->handler()(new PatchHostCategoryCommand(
            id: new HostCategoryId(12),
            actor: TestActingUsers::unrestricted(),
            hostIds: ListChange::add([new HostId(4), new HostId(3)]),
            hostTemplateIds: ListChange::add([new HostTemplateId(9)]),
        ));

        self::assertSame([3, 8, 4], $this->hostIdValues($category));
        self::assertSame([7, 9], $this->hostTemplateIdValues($category));
    }

    public function testAHostOutOfTheActorScopeIsRefusedLikeAnUnknownOneOnItsField(): void
    {
        try {
            $this->handler()(new PatchHostCategoryCommand(
                id: new HostCategoryId(12),
                actor: TestActingUsers::restricted(5),
                hostIds: ListChange::add([new HostId(4), new HostId(8), new HostId(99)]),
            ));
            self::fail('The hosts were accepted.');
        } catch (HostNotFoundException $exception) {
            self::assertSame(['hostIds' => [8, 99]], $exception->criteria);
        }

        $this->assertNothingWasStored();
    }

    public function testAnUnknownHostTemplateIsRefusedOnItsField(): void
    {
        try {
            $this->handler()(new PatchHostCategoryCommand(
                id: new HostCategoryId(12),
                actor: TestActingUsers::unrestricted(),
                hostTemplateIds: ListChange::replace([new HostTemplateId(9), new HostTemplateId(99)]),
            ));
            self::fail('The host templates were accepted.');
        } catch (HostTemplateNotFoundException $exception) {
            self::assertSame(['hostTemplateIds' => [99]], $exception->criteria);
        }

        $this->assertNothingWasStored();
    }

    public function testRemovingAnUnknownLinkIsNotAnError(): void
    {
        $category = $this->handler()(new PatchHostCategoryCommand(
            id: new HostCategoryId(12),
            actor: TestActingUsers::restricted(5),
            hostIds: ListChange::remove([new HostId(99)]),
            hostTemplateIds: ListChange::remove([new HostTemplateId(99)]),
        ));

        self::assertSame([3, 8], $this->hostIdValues($category));
        $this->assertNothingWasStored();
    }

    public function testANameUsedByAnotherCategoryOrASeverityIsRefused(): void
    {
        $this->repository->hostCategories[13] = new HostCategory(new HostCategoryId(13), new HostCategoryName('windows'));
        $this->repository->severityNames = ['critical'];

        foreach (['WINDOWS', 'Critical'] as $name) {
            try {
                $this->handler()($this->renaming($name));
                self::fail("The name {$name} was accepted.");
            } catch (HostCategoryAlreadyExistsException $exception) {
                self::assertSame(['name' => $name], $exception->criteria);
            }
        }

        $this->assertNothingWasStored();
    }

    public function testTheCategoryKeepsItsOwnNameWhateverTheCase(): void
    {
        $category = $this->handler()($this->renaming('LINUX'));

        self::assertSame('LINUX', $category->name->value);
        self::assertSame([$category], $this->repository->updated);
    }

    public function testAnUnknownHostIsReportedBeforeATakenName(): void
    {
        $this->repository->hostCategories[13] = new HostCategory(new HostCategoryId(13), new HostCategoryName('windows'));

        $this->expectException(HostNotFoundException::class);

        $this->handler()(new PatchHostCategoryCommand(
            id: new HostCategoryId(12),
            actor: TestActingUsers::restricted(5),
            name: new HostCategoryName('windows'),
            hostIds: ListChange::add([new HostId(99)]),
        ));
    }

    public function testAnUnknownCategoryIsNotFound(): void
    {
        try {
            $this->handler()(new PatchHostCategoryCommand(new HostCategoryId(99), TestActingUsers::unrestricted(), activated: false));
            self::fail('The category was found.');
        } catch (HostCategoryNotFoundException $exception) {
            self::assertSame(['categoryIds' => [99]], $exception->criteria);
        }

        $this->assertNothingWasStored();
    }

    private function renaming(string $name, ?ActingUser $actor = null): PatchHostCategoryCommand
    {
        return new PatchHostCategoryCommand(
            id: new HostCategoryId(12),
            actor: $actor ?? TestActingUsers::unrestricted(),
            name: new HostCategoryName($name),
        );
    }

    private function assertNothingWasStored(): void
    {
        self::assertSame([], $this->repository->updated);
        self::assertSame([], $this->repository->activationUpdates);
        self::assertSame([], $this->eventBus->getDispatchedEvents(HostCategoryUpdated::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostCategoryEnabled::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostCategoryDisabled::class));
    }

    /**
     * @return list<int>
     */
    private function hostIdValues(HostCategory $category): array
    {
        return array_map(static fn (HostId $id): int => $id->value, array_values($category->hostIds->toArray()));
    }

    /**
     * @return list<int>
     */
    private function hostTemplateIdValues(HostCategory $category): array
    {
        return array_map(static fn (HostTemplateId $id): int => $id->value, array_values($category->hostTemplateIds->toArray()));
    }

    private function handler(): PatchHostCategoryCommandHandler
    {
        return new PatchHostCategoryCommandHandler(
            $this->repository,
            $this->hostRepository,
            $this->hostTemplateRepository,
            new AccessScopeResolver($this->resourceAccess),
            $this->eventBus,
            new MockClock(new \DateTimeImmutable('2026-12-31T10:00:00+00:00')),
        );
    }

    private function host(string $name): Host
    {
        return new Host(
            id: null,
            name: new HostName($name),
            alias: null,
            address: new HostAddress('127.0.0.1'),
            activated: true,
            pollerId: new PollerId(1),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
        );
    }
}
