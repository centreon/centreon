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

use App\Security\Application\Command\PatchActionAccessCommand;
use App\Security\Application\Command\PatchActionAccessCommandHandler;
use App\Security\Application\Service\ActionAccessLinkGuard;
use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Event\ActionAccessDisabled;
use App\Security\Domain\Event\ActionAccessEnabled;
use App\Security\Domain\Event\ActionAccessUpdated;
use App\Security\Domain\Exception\ActionAccessAlreadyExistsException;
use App\Security\Domain\Exception\ActionAccessLinkNotFoundException;
use App\Shared\Domain\Event\EventInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\MockClock;
use Tests\App\Security\Infrastructure\Double\FakeAccessActionRepository;
use Tests\App\Security\Infrastructure\Double\FakeLinkedAccessGroupRepository;

final class PatchActionAccessCommandHandlerTest extends ActionAccessHandlerTestCase
{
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

    public function testAnActionThePlatformDoesNotHaveIsKeptButNotAdded(): void
    {
        $this->store('Operators', [], [AccessActionEnum::HostChecks]);

        $actionAccess = $this->patch(new PatchActionAccessCommand(new ActionAccessId(1), $this->actor, actions: [AccessActionEnum::HostChecks, AccessActionEnum::TopCounter]));
        self::assertContains(AccessActionEnum::HostChecks, $actionAccess->actions);

        $this->expectException(ActionAccessLinkNotFoundException::class);
        $this->patch(new PatchActionAccessCommand(new ActionAccessId(1), $this->actor, actions: [AccessActionEnum::HostChecks, AccessActionEnum::ServiceChecks]));
    }

    public function testAPatchClearsATextAndTheActions(): void
    {
        $this->store('Operators', [10], [AccessActionEnum::TopCounter]);

        $actionAccess = $this->patch(new PatchActionAccessCommand(new ActionAccessId(1), $this->actor, description: '', actions: []));

        self::assertSame(['', [10], []], [$actionAccess->description, $actionAccess->accessGroupIds, $actionAccess->actions]);
    }

    public function testAPatchRefusesTheNameOfAnotherActionAccess(): void
    {
        $this->store('Operators');
        $this->store('Guests');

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
        $this->store('Operators', isActivated: ! $isActivated);

        $this->patch(new PatchActionAccessCommand(new ActionAccessId(1), $this->actor, isActivated: $isActivated));

        self::assertSame([$expectedEvent], $this->eventBus->getDispatchedEventClasses());
    }

    public function testAPatchThatChangesNothingDoesNothing(): void
    {
        $this->store('Operators', [10]);

        $this->patch(new PatchActionAccessCommand(new ActionAccessId(1), $this->actor, isActivated: true, accessGroupIds: [10], actions: []));

        self::assertSame([], $this->repository->calls);
        self::assertSame([], $this->eventBus->getDispatchedEventClasses());
    }

    public function testAChangeOfTheStatusAndOfATextIsAnUpdate(): void
    {
        $this->store('Operators');

        $this->patch(new PatchActionAccessCommand(new ActionAccessId(1), $this->actor, description: 'other', isActivated: false));

        self::assertSame(['refresh 1', 'update 1', 'refresh 1'], $this->repository->calls);
        self::assertSame([ActionAccessUpdated::class], $this->eventBus->getDispatchedEventClasses());
    }

    private function patch(PatchActionAccessCommand $command): ActionAccess
    {
        $handler = new PatchActionAccessCommandHandler($this->repository, new ActionAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11]), new FakeAccessActionRepository()), $this->eventBus, new MockClock());

        return $handler($command);
    }
}
