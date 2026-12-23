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

use App\Security\Application\Command\CreateActionAccessCommand;
use App\Security\Application\Command\CreateActionAccessCommandHandler;
use App\Security\Application\Command\DeleteActionAccessCommand;
use App\Security\Application\Command\DeleteActionAccessCommandHandler;
use App\Security\Application\Command\DuplicateActionAccessesCommand;
use App\Security\Application\Command\DuplicateActionAccessesCommandHandler;
use App\Security\Application\Command\PatchActionAccessCommand;
use App\Security\Application\Command\PatchActionAccessCommandHandler;
use App\Security\Application\Service\ActionAccessLinkGuard;
use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Event\ActionAccessCreated;
use App\Security\Domain\Event\ActionAccessDeleted;
use App\Security\Domain\Event\ActionAccessDisabled;
use App\Security\Domain\Event\ActionAccessEnabled;
use App\Security\Domain\Event\ActionAccessUpdated;
use App\Security\Domain\Exception\ActionAccessAlreadyExistsException;
use App\Security\Domain\Exception\ActionAccessLinkNotFoundException;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\Security\Infrastructure\Double\FakeActionAccessRepository;
use Tests\App\Security\Infrastructure\Double\FakeLinkedAccessGroupRepository;
use Tests\App\Shared\Double\EventBusSpy;

final class ActionAccessCommandHandlersTest extends TestCase
{
    private FakeActionAccessRepository $repository;

    private EventBusSpy $eventBus;

    private ActingUser $actor;

    protected function setUp(): void
    {
        $this->repository = new FakeActionAccessRepository();
        $this->eventBus = new EventBusSpy();
        $this->actor = new ActingUser(new UserId(7), true);
    }

    public function testItCreatesAnActionAccess(): void
    {
        $actionAccess = $this->create('Operators', [11, 10, 11], [AccessActionEnum::HostComment, AccessActionEnum::TopCounter, AccessActionEnum::HostComment]);

        self::assertSame([10, 11], $actionAccess->accessGroupIds);
        self::assertSame([AccessActionEnum::TopCounter, AccessActionEnum::HostComment], $actionAccess->actions);
        self::assertSame(['add 1', 'refresh 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(ActionAccessCreated::class, 1));
    }

    public function testItRefusesANameAlreadyTaken(): void
    {
        $this->store('Operators');

        $this->expectException(ActionAccessAlreadyExistsException::class);

        $this->create('Operators');
    }

    public function testItRefusesAnUnknownAccessGroupOnItsField(): void
    {
        try {
            $this->create('Operators', [10, 98]);
            self::fail('The unknown access group should be refused.');
        } catch (ActionAccessLinkNotFoundException $exception) {
            self::assertSame(['accessGroupIds' => [98]], $exception->criteria);
        }

        self::assertSame([], $this->repository->calls);
    }

    public function testAPatchKeepsWhatItLeavesOutAndChecksWhatItAddsOnly(): void
    {
        // the group 50 is unknown, but was there before
        $this->store('Operators', [50], [AccessActionEnum::TopCounter]);

        $actionAccess = $this->patch(new PatchActionAccessCommand(
            new ActionAccessId(1),
            $this->actor,
            accessGroupIds: [10, 50],
            actions: [AccessActionEnum::HostComment],
        ));

        self::assertSame('Operators', $actionAccess->name->value);
        self::assertSame('description', $actionAccess->description);
        self::assertSame([10, 50], $actionAccess->accessGroupIds);
        self::assertSame([AccessActionEnum::HostComment], $actionAccess->actions);
        self::assertSame(['refresh 1', 'update 1', 'refresh 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(ActionAccessUpdated::class, 1));
    }

    public function testAPatchClearsATextAndTheActions(): void
    {
        $this->store('Operators', [10], [AccessActionEnum::TopCounter]);

        $actionAccess = $this->patch(new PatchActionAccessCommand(new ActionAccessId(1), $this->actor, description: '', actions: []));

        self::assertSame(['', [10], []], [$actionAccess->description, $actionAccess->accessGroupIds, $actionAccess->actions]);
    }

    public function testAPatchRefusesTheNameOfAnotherActionAccessButNotItsOwn(): void
    {
        $this->store('Operators');
        $this->store('Guests');

        $this->patch(new PatchActionAccessCommand(new ActionAccessId(2), $this->actor, name: new ActionAccessName('Guests')));

        $this->expectException(ActionAccessAlreadyExistsException::class);
        $this->patch(new PatchActionAccessCommand(new ActionAccessId(2), $this->actor, name: new ActionAccessName('Operators')));
    }

    /**
     * @return iterable<string, array{bool, class-string<EventInterface>}>
     */
    public static function provideStatuses(): iterable
    {
        yield 'enabled' => [true, ActionAccessEnabled::class];

        yield 'disabled' => [false, ActionAccessDisabled::class];
    }

    /**
     * @param class-string<EventInterface> $expectedEvent
     */
    #[DataProvider('provideStatuses')]
    public function testAChangeOfTheStatusAloneHasItsOwnEvent(bool $isActivated, string $expectedEvent): void
    {
        $this->store('Operators');

        $this->patch(new PatchActionAccessCommand(new ActionAccessId(1), $this->actor, isActivated: $isActivated));

        self::assertSame([$expectedEvent], $this->eventBus->getDispatchedEventClasses());
    }

    public function testItDeletesAnActionAccessOnceTheMembersAreTold(): void
    {
        $this->store('Operators');

        (new DeleteActionAccessCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DeleteActionAccessCommand(new ActionAccessId(1), $this->actor),
        );

        self::assertSame(['refresh 1', 'delete 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(ActionAccessDeleted::class, 1));
    }

    public function testItDuplicatesUnderTheFirstFreeNames(): void
    {
        $actions = [AccessActionEnum::TopCounter];
        $this->store('Operators', [10], $actions);
        $this->store('Operators_1');
        $this->store(str_repeat('n', ActionAccessName::MAX_LENGTH));

        $result = (new DuplicateActionAccessesCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DuplicateActionAccessesCommand(
                new Collection([new ActionAccessId(1), new ActionAccessId(3), new ActionAccessId(404)], ActionAccessId::class),
                $this->actor,
                2,
            ),
        );

        self::assertSame(
            ['Operators_2', 'Operators_3'],
            array_map(static fn (ActionAccess $copy): string => $copy->name->value, $result->copies->toArray()),
        );
        foreach ($result->copies as $copy) {
            self::assertSame(['description', [10], $actions], [$copy->description, $copy->accessGroupIds, $copy->actions]);
        }
        self::assertSame([404], $result->missingIds);
        self::assertSame([3], $result->nameTooLongIds);
    }

    /**
     * @param list<int> $accessGroupIds
     * @param list<AccessActionEnum> $actions
     */
    private function store(string $name, array $accessGroupIds = [], array $actions = []): void
    {
        $this->repository->add(new ActionAccess(null, new ActionAccessName($name), 'description', true, $accessGroupIds, $actions));
        $this->repository->calls = [];
    }

    /**
     * @param list<int> $accessGroupIds
     * @param list<AccessActionEnum> $actions
     */
    private function create(string $name, array $accessGroupIds = [], array $actions = []): ActionAccess
    {
        $handler = new CreateActionAccessCommandHandler($this->repository, new ActionAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11])), $this->eventBus, new MockClock());

        return $handler(new CreateActionAccessCommand(new ActionAccessName($name), $this->actor, accessGroupIds: $accessGroupIds, actions: $actions));
    }

    private function patch(PatchActionAccessCommand $command): ActionAccess
    {
        $handler = new PatchActionAccessCommandHandler($this->repository, new ActionAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11])), $this->eventBus, new MockClock());

        return $handler($command);
    }
}
