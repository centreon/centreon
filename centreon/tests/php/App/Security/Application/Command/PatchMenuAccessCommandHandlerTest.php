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

use App\Security\Application\Command\PatchMenuAccessCommand;
use App\Security\Application\Command\PatchMenuAccessCommandHandler;
use App\Security\Application\Service\MenuAccessLinkGuard;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\MenuPageRightEnum;
use App\Security\Domain\Aggregate\MenuPageRights;
use App\Security\Domain\Event\MenuAccessDisabled;
use App\Security\Domain\Event\MenuAccessEnabled;
use App\Security\Domain\Event\MenuAccessUpdated;
use App\Security\Domain\Exception\MenuAccessAlreadyExistsException;
use App\Shared\Domain\Event\EventInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\MockClock;
use Tests\App\Security\Infrastructure\Double\FakeLinkedAccessGroupRepository;

final class PatchMenuAccessCommandHandlerTest extends MenuAccessHandlerTestCase
{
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

    public function testAPatchRefusesTheNameOfAnotherMenuAccess(): void
    {
        $this->store('Operators');
        $this->store('Guests');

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
        $this->store('Operators', isActivated: ! $isActivated);

        $this->patch(new PatchMenuAccessCommand(new MenuAccessId(1), $this->actor, isActivated: $isActivated));

        self::assertSame([$expectedEvent], $this->eventBus->getDispatchedEventClasses());
    }

    public function testAPatchThatChangesNothingDoesNothing(): void
    {
        $this->store('Operators', [10]);

        $this->patch(new PatchMenuAccessCommand(new MenuAccessId(1), $this->actor, isActivated: true, accessGroupIds: [10], pageRights: new MenuPageRights()));

        self::assertSame([], $this->repository->calls);
        self::assertSame([], $this->eventBus->getDispatchedEventClasses());
    }

    public function testAChangeOfTheStatusAndOfATextIsAnUpdate(): void
    {
        $this->store('Operators');

        $this->patch(new PatchMenuAccessCommand(new MenuAccessId(1), $this->actor, alias: 'other', isActivated: false));

        self::assertSame(['refresh 1', 'update 1', 'refresh 1'], $this->repository->calls);
        self::assertSame([MenuAccessUpdated::class], $this->eventBus->getDispatchedEventClasses());
    }

    private function patch(PatchMenuAccessCommand $command): MenuAccess
    {
        $handler = new PatchMenuAccessCommandHandler($this->repository, new MenuAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11]), $this->repository), $this->eventBus, new MockClock());

        return $handler($command);
    }
}
