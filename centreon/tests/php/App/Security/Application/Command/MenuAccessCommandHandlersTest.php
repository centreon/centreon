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

use App\Security\Application\Command\CreateMenuAccessCommand;
use App\Security\Application\Command\CreateMenuAccessCommandHandler;
use App\Security\Application\Command\DeleteMenuAccessCommand;
use App\Security\Application\Command\DeleteMenuAccessCommandHandler;
use App\Security\Application\Command\DuplicateMenuAccessesCommand;
use App\Security\Application\Command\DuplicateMenuAccessesCommandHandler;
use App\Security\Application\Command\PatchMenuAccessCommand;
use App\Security\Application\Command\PatchMenuAccessCommandHandler;
use App\Security\Application\Service\MenuAccessLinkGuard;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\MenuPageRightEnum;
use App\Security\Domain\Aggregate\MenuPageRights;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Event\MenuAccessCreated;
use App\Security\Domain\Event\MenuAccessDeleted;
use App\Security\Domain\Event\MenuAccessDisabled;
use App\Security\Domain\Event\MenuAccessEnabled;
use App\Security\Domain\Event\MenuAccessUpdated;
use App\Security\Domain\Exception\MenuAccessAlreadyExistsException;
use App\Security\Domain\Exception\MenuAccessLinkNotFoundException;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\Security\Infrastructure\Double\FakeLinkedAccessGroupRepository;
use Tests\App\Security\Infrastructure\Double\FakeMenuAccessRepository;
use Tests\App\Shared\Double\EventBusSpy;

final class MenuAccessCommandHandlersTest extends TestCase
{
    private FakeMenuAccessRepository $repository;

    private EventBusSpy $eventBus;

    private ActingUser $actor;

    protected function setUp(): void
    {
        $this->repository = new FakeMenuAccessRepository(pageIds: [20, 21]);
        $this->eventBus = new EventBusSpy();
        $this->actor = new ActingUser(new UserId(7), true);
    }

    public function testItCreatesAMenuAccess(): void
    {
        $menuAccess = $this->create('Operators', [11, 10, 11], new MenuPageRights([21 => MenuPageRightEnum::ReadOnly]));

        self::assertSame([10, 11], $menuAccess->accessGroupIds);
        self::assertSame(['add 1', 'refresh 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(MenuAccessCreated::class, 1));
    }

    public function testItRefusesANameAlreadyTaken(): void
    {
        $this->store('Operators');

        $this->expectException(MenuAccessAlreadyExistsException::class);

        $this->create('Operators');
    }

    public function testItRefusesAnUnknownAccessGroupOrPageOnItsField(): void
    {
        foreach ([
            [['accessGroupIds' => [98]], [10, 98], new MenuPageRights()],
            [['pages' => [99]], [], new MenuPageRights([20 => MenuPageRightEnum::ReadOnly, 99 => MenuPageRightEnum::ReadOnly])],
        ] as [$criteria, $groupIds, $rights]) {
            try {
                $this->create('Operators', $groupIds, $rights);
                self::fail('The unknown link should be refused.');
            } catch (MenuAccessLinkNotFoundException $exception) {
                self::assertSame($criteria, $exception->criteria);
            }
        }

        self::assertSame([], $this->repository->calls);
    }

    public function testAPatchKeepsWhatItLeavesOutAndChecksWhatItAddsOnly(): void
    {
        // the group 50 and the page 60 are unknown, but were there before
        $this->store('Operators', [50], new MenuPageRights([60 => MenuPageRightEnum::ReadOnly]));

        $menuAccess = $this->patch(new PatchMenuAccessCommand(
            new MenuAccessId(1),
            $this->actor,
            accessGroupIds: [10, 50],
            pageRights: new MenuPageRights([20 => MenuPageRightEnum::ReadWrite, 60 => MenuPageRightEnum::ReadWrite]),
        ));

        self::assertSame('Operators', $menuAccess->name->value);
        self::assertSame('alias', $menuAccess->alias);
        self::assertSame('comment', $menuAccess->comment);
        self::assertSame([10, 50], $menuAccess->accessGroupIds);
        self::assertSame([20, 60], $menuAccess->pageRights->pageIds());
        self::assertSame(['refresh 1', 'update 1', 'refresh 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(MenuAccessUpdated::class, 1));
    }

    public function testAPatchClearsATextAndTheRights(): void
    {
        $this->store('Operators', [10], new MenuPageRights([20 => MenuPageRightEnum::ReadOnly]));

        $menuAccess = $this->patch(new PatchMenuAccessCommand(new MenuAccessId(1), $this->actor, alias: '', comment: '', pageRights: new MenuPageRights()));

        self::assertSame(['', '', [10], []], [$menuAccess->alias, $menuAccess->comment, $menuAccess->accessGroupIds, $menuAccess->pageRights->byPageId]);
    }

    public function testAPatchRefusesTheNameOfAnotherMenuAccessButNotItsOwn(): void
    {
        $this->store('Operators');
        $this->store('Guests');

        $this->patch(new PatchMenuAccessCommand(new MenuAccessId(2), $this->actor, name: new MenuAccessName('Guests')));

        $this->expectException(MenuAccessAlreadyExistsException::class);
        $this->patch(new PatchMenuAccessCommand(new MenuAccessId(2), $this->actor, name: new MenuAccessName('Operators')));
    }

    /**
     * @return iterable<string, array{bool, class-string<EventInterface>}>
     */
    public static function provideStatuses(): iterable
    {
        yield 'enabled' => [true, MenuAccessEnabled::class];

        yield 'disabled' => [false, MenuAccessDisabled::class];
    }

    /**
     * @param class-string<EventInterface> $expectedEvent
     */
    #[DataProvider('provideStatuses')]
    public function testAChangeOfTheStatusAloneHasItsOwnEvent(bool $isActivated, string $expectedEvent): void
    {
        $this->store('Operators');

        $this->patch(new PatchMenuAccessCommand(new MenuAccessId(1), $this->actor, isActivated: $isActivated));

        self::assertSame([$expectedEvent], $this->eventBus->getDispatchedEventClasses());
    }

    public function testItDeletesAMenuAccessOnceTheMembersAreTold(): void
    {
        $this->store('Operators');

        (new DeleteMenuAccessCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DeleteMenuAccessCommand(new MenuAccessId(1), $this->actor),
        );

        self::assertSame(['refresh 1', 'delete 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(MenuAccessDeleted::class, 1));
    }

    public function testItDuplicatesUnderTheFirstFreeNames(): void
    {
        $rights = new MenuPageRights([20 => MenuPageRightEnum::ReadOnly]);
        $this->store('Operators', [10], $rights);
        $this->store('Operators_1');
        $this->store(str_repeat('n', MenuAccessName::MAX_LENGTH));

        $result = (new DuplicateMenuAccessesCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DuplicateMenuAccessesCommand(
                new Collection([new MenuAccessId(1), new MenuAccessId(3), new MenuAccessId(404)], MenuAccessId::class),
                $this->actor,
                2,
            ),
        );

        self::assertSame(
            ['Operators_2', 'Operators_3'],
            array_map(static fn (MenuAccess $copy): string => $copy->name->value, $result->copies->toArray()),
        );
        foreach ($result->copies as $copy) {
            self::assertSame(['alias', 'comment', [10], $rights], [$copy->alias, $copy->comment, $copy->accessGroupIds, $copy->pageRights]);
        }
        self::assertSame([404], $result->missingIds);
        self::assertSame([3], $result->nameTooLongIds);
    }

    /**
     * @param list<int> $accessGroupIds
     */
    private function store(string $name, array $accessGroupIds = [], MenuPageRights $rights = new MenuPageRights()): void
    {
        $this->repository->add(new MenuAccess(null, new MenuAccessName($name), 'alias', 'comment', true, $accessGroupIds, $rights));
        $this->repository->calls = [];
    }

    /**
     * @param list<int> $accessGroupIds
     */
    private function create(string $name, array $accessGroupIds = [], MenuPageRights $rights = new MenuPageRights()): MenuAccess
    {
        $handler = new CreateMenuAccessCommandHandler($this->repository, new MenuAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11]), $this->repository), $this->eventBus, new MockClock());

        return $handler(new CreateMenuAccessCommand(new MenuAccessName($name), $this->actor, accessGroupIds: $accessGroupIds, pageRights: $rights));
    }

    private function patch(PatchMenuAccessCommand $command): MenuAccess
    {
        $handler = new PatchMenuAccessCommandHandler($this->repository, new MenuAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11]), $this->repository), $this->eventBus, new MockClock());

        return $handler($command);
    }
}
