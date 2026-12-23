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

namespace Tests\App\Security\Application\Command;

use App\Security\Application\Command\CreateResourceAccessCommand;
use App\Security\Application\Command\CreateResourceAccessCommandHandler;
use App\Security\Application\Command\DeleteResourceAccessCommand;
use App\Security\Application\Command\DeleteResourceAccessCommandHandler;
use App\Security\Application\Command\DuplicateResourceAccessesCommand;
use App\Security\Application\Command\DuplicateResourceAccessesCommandHandler;
use App\Security\Application\Command\PatchResourceAccessCommand;
use App\Security\Application\Command\PatchResourceAccessCommandHandler;
use App\Security\Application\Service\ResourceAccessLinkGuard;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Event\ResourceAccessCreated;
use App\Security\Domain\Event\ResourceAccessDeleted;
use App\Security\Domain\Event\ResourceAccessDisabled;
use App\Security\Domain\Event\ResourceAccessEnabled;
use App\Security\Domain\Event\ResourceAccessUpdated;
use App\Security\Domain\Exception\ResourceAccessAlreadyExistsException;
use App\Security\Domain\Exception\ResourceAccessLinkNotFoundException;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\Security\Infrastructure\Double\FakeLinkedAccessGroupRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessConfigurationRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessTargetRepository;
use Tests\App\Shared\Double\EventBusSpy;

final class ResourceAccessCommandHandlersTest extends TestCase
{
    private FakeResourceAccessConfigurationRepository $repository;

    private EventBusSpy $eventBus;

    private ActingUser $actor;

    protected function setUp(): void
    {
        $this->repository = new FakeResourceAccessConfigurationRepository();
        $this->eventBus = new EventBusSpy();
        $this->actor = new ActingUser(new UserId(7), true);
    }

    public function testItCreatesAResourceAccess(): void
    {
        $resourceAccess = $this->create('Operators', [11, 10, 11], new ResourceAccessTargets(['hosts' => [21, 20, 21]], ['host_groups' => true]));

        self::assertSame([10, 11], $resourceAccess->accessGroupIds);
        self::assertSame([20, 21], $resourceAccess->targets->of(ResourceAccessTargetTypeEnum::Host));
        self::assertSame([ResourceAccessTargetTypeEnum::HostGroup], $resourceAccess->targets->wholeTypes());
        self::assertSame(['add 1', 'refresh 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(ResourceAccessCreated::class, 1));
    }

    public function testItRefusesANameAlreadyTaken(): void
    {
        $this->store('Operators');

        $this->expectException(ResourceAccessAlreadyExistsException::class);

        $this->create('Operators');
    }

    public function testItRefusesAnUnknownAccessGroupOnItsField(): void
    {
        try {
            $this->create('Operators', [10, 98]);
            self::fail('The unknown access group should be refused.');
        } catch (ResourceAccessLinkNotFoundException $exception) {
            self::assertSame(['accessGroupIds' => [98]], $exception->criteria);
        }

        self::assertSame([], $this->repository->calls);
    }

    public function testItRefusesAnUnknownTargetOnItsField(): void
    {
        $this->expectExceptionObject(ResourceAccessLinkNotFoundException::forTargets(ResourceAccessTargetTypeEnum::ExcludedHost, [98]));

        $this->create('Operators', targets: new ResourceAccessTargets(['excluded_hosts' => [20, 98]]));
    }

    public function testThePreviousTargetsAreForgottenOnceTheTypeIsIncludedAsAWhole(): void
    {
        $this->store('Operators', [], new ResourceAccessTargets(['hosts' => [20]]));

        $this->patch(new PatchResourceAccessCommand(new ResourceAccessId(1), $this->actor, includesAll: ['hosts' => true]));
        $resourceAccess = $this->patch(new PatchResourceAccessCommand(new ResourceAccessId(1), $this->actor, includesAll: ['hosts' => false]));

        self::assertSame([], $resourceAccess->targets->of(ResourceAccessTargetTypeEnum::Host));
        self::assertSame([], $resourceAccess->targets->wholeTypes());
    }

    public function testAPatchKeepsWhatItLeavesOutAndChecksWhatItAddsOnly(): void
    {
        // the group 50 and the host 60 are unknown, but were there before
        $this->store('Operators', [50], new ResourceAccessTargets(['hosts' => [60], 'pollers' => [21]]));

        $resourceAccess = $this->patch(new PatchResourceAccessCommand(
            new ResourceAccessId(1),
            $this->actor,
            accessGroupIds: [10, 50],
            targetIds: ['hosts' => [20, 60]],
            includesAll: ['service_groups' => true],
        ));

        self::assertSame('Operators', $resourceAccess->name->value);
        self::assertSame('description', $resourceAccess->description);
        self::assertSame([10, 50], $resourceAccess->accessGroupIds);
        self::assertSame([20, 60], $resourceAccess->targets->of(ResourceAccessTargetTypeEnum::Host));
        self::assertSame([21], $resourceAccess->targets->of(ResourceAccessTargetTypeEnum::Poller));
        self::assertTrue($resourceAccess->targets->includesAll(ResourceAccessTargetTypeEnum::ServiceGroup));
        self::assertSame(['refresh 1', 'update 1', 'refresh 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(ResourceAccessUpdated::class, 1));
    }

    public function testAPatchClearsATextAndSomeTargets(): void
    {
        $this->store('Operators', [10], new ResourceAccessTargets(['hosts' => [20]]));

        $resourceAccess = $this->patch(new PatchResourceAccessCommand(new ResourceAccessId(1), $this->actor, description: '', targetIds: ['hosts' => []]));

        self::assertSame(['', [10], []], [$resourceAccess->description, $resourceAccess->accessGroupIds, $resourceAccess->targets->of(ResourceAccessTargetTypeEnum::Host)]);
    }

    public function testAPatchRefusesTheNameOfAnotherResourceAccessButNotItsOwn(): void
    {
        $this->store('Operators');
        $this->store('Guests');

        $this->patch(new PatchResourceAccessCommand(new ResourceAccessId(2), $this->actor, name: new ResourceAccessName('Guests')));

        $this->expectException(ResourceAccessAlreadyExistsException::class);
        $this->patch(new PatchResourceAccessCommand(new ResourceAccessId(2), $this->actor, name: new ResourceAccessName('Operators')));
    }

    /**
     * @return iterable<string, array{bool, class-string<EventInterface>}>
     */
    public static function provideStatuses(): iterable
    {
        yield 'enabled' => [true, ResourceAccessEnabled::class];

        yield 'disabled' => [false, ResourceAccessDisabled::class];
    }

    /**
     * @param class-string<EventInterface> $expectedEvent
     */
    #[DataProvider('provideStatuses')]
    public function testAChangeOfTheStatusAloneHasItsOwnEvent(bool $isActivated, string $expectedEvent): void
    {
        $this->store('Operators');

        $this->patch(new PatchResourceAccessCommand(new ResourceAccessId(1), $this->actor, isActivated: $isActivated));

        self::assertSame([$expectedEvent], $this->eventBus->getDispatchedEventClasses());
    }

    public function testItDeletesAResourceAccessOnceTheMembersAreTold(): void
    {
        $this->store('Operators');

        (new DeleteResourceAccessCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DeleteResourceAccessCommand(new ResourceAccessId(1), $this->actor),
        );

        self::assertSame(['refresh 1', 'delete 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(ResourceAccessDeleted::class, 1));
    }

    public function testItDuplicatesUnderTheFirstFreeNames(): void
    {
        $targets = new ResourceAccessTargets(['hosts' => [20]], ['host_groups' => true]);
        $this->store('Operators', [10], $targets);
        $this->store('Operators_1');
        $this->store(str_repeat('n', ResourceAccessName::MAX_LENGTH));

        $result = (new DuplicateResourceAccessesCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DuplicateResourceAccessesCommand(
                new Collection([new ResourceAccessId(1), new ResourceAccessId(3), new ResourceAccessId(404)], ResourceAccessId::class),
                $this->actor,
                2,
            ),
        );

        self::assertSame(
            ['Operators_2', 'Operators_3'],
            array_map(static fn (ResourceAccess $copy): string => $copy->name->value, $result->copies->toArray()),
        );
        foreach ($result->copies as $copy) {
            self::assertSame(['description', [10], $targets], [$copy->description, $copy->accessGroupIds, $copy->targets]);
        }
        self::assertSame([404], $result->missingIds);
        self::assertSame([3], $result->nameTooLongIds);
    }

    /**
     * @param list<int> $accessGroupIds
     */
    private function store(string $name, array $accessGroupIds = [], ResourceAccessTargets $targets = new ResourceAccessTargets()): void
    {
        $this->repository->add(new ResourceAccess(null, new ResourceAccessName($name), 'description', 'comment', true, $accessGroupIds, $targets));
        $this->repository->calls = [];
    }

    /**
     * @param list<int> $accessGroupIds
     */
    private function create(string $name, array $accessGroupIds = [], ResourceAccessTargets $targets = new ResourceAccessTargets()): ResourceAccess
    {
        $handler = new CreateResourceAccessCommandHandler($this->repository, new ResourceAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11]), new FakeResourceAccessTargetRepository([20, 21])), $this->eventBus, new MockClock());

        return $handler(new CreateResourceAccessCommand(new ResourceAccessName($name), $this->actor, accessGroupIds: $accessGroupIds, targets: $targets));
    }

    private function patch(PatchResourceAccessCommand $command): ResourceAccess
    {
        $handler = new PatchResourceAccessCommandHandler($this->repository, new ResourceAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11]), new FakeResourceAccessTargetRepository([20, 21])), $this->eventBus, new MockClock());

        return $handler($command);
    }
}
