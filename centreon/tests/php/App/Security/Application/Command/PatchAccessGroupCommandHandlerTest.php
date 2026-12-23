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

use App\Security\Application\Command\PatchAccessGroupCommand;
use App\Security\Application\Command\PatchAccessGroupCommandHandler;
use App\Security\Application\Service\AccessGroupLinkGuard;
use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Event\AccessGroupDisabled;
use App\Security\Domain\Event\AccessGroupEnabled;
use App\Security\Domain\Event\AccessGroupUpdated;
use App\Security\Domain\Exception\AccessGroupAlreadyExistsException;
use App\Shared\Domain\Event\EventInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\MockClock;

final class PatchAccessGroupCommandHandlerTest extends AccessGroupHandlerTestCase
{
    public function testAPatchKeepsWhatItLeavesOut(): void
    {
        $this->store('Night shift', new AccessGroupLinks(['contact' => [10], 'menu_access' => [11]]));

        $group = $this->patch(new PatchAccessGroupCommand(new AccessGroupId(1), $this->actor, links: ['contact' => [12]]));

        self::assertSame('Night shift', $group->name->value);
        self::assertSame([12], $group->links->of(AccessGroupLinkTypeEnum::Contact));
        self::assertSame([11], $group->links->of(AccessGroupLinkTypeEnum::MenuAccess));
        // the members who leave, then those who join
        self::assertSame(['refresh 1', 'update 1', 'refresh 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(AccessGroupUpdated::class, 1));
    }

    public function testAPatchChecksTheAddedLinksOnly(): void
    {
        $this->store('Night shift', new AccessGroupLinks(['contact' => [50]]));

        $group = $this->patch(new PatchAccessGroupCommand(new AccessGroupId(1), $this->actor, links: ['contact' => [10, 50]]));

        self::assertSame([10, 50], $group->links->of(AccessGroupLinkTypeEnum::Contact));
    }

    public function testAPatchRefusesTheNameOfAnotherGroup(): void
    {
        $this->store('Night shift');
        $this->store('Day shift');

        $this->expectException(AccessGroupAlreadyExistsException::class);
        $this->patch(new PatchAccessGroupCommand(new AccessGroupId(2), $this->actor, name: new AccessGroupName('Night shift')));
    }

    /**
     * @return iterable<string, array{bool, class-string<EventInterface>}>
     */
    public static function provideStatuses(): iterable
    {
        yield 'enabled' => [true, AccessGroupEnabled::class];

        yield 'disabled' => [false, AccessGroupDisabled::class];
    }

    /**
     * @param class-string<EventInterface> $expectedEvent
     */
    #[DataProvider('provideStatuses')]
    public function testAChangeOfTheStatusAloneHasItsOwnEvent(bool $isActivated, string $expectedEvent): void
    {
        $this->store('Night shift', isActivated: ! $isActivated);

        $this->patch(new PatchAccessGroupCommand(new AccessGroupId(1), $this->actor, isActivated: $isActivated));

        self::assertSame([$expectedEvent], $this->eventBus->getDispatchedEventClasses());
    }

    public function testAPatchThatChangesNothingDoesNothing(): void
    {
        $this->store('Night shift', new AccessGroupLinks(['contact' => [10]]));

        $this->patch(new PatchAccessGroupCommand(new AccessGroupId(1), $this->actor, isActivated: true, links: ['contact' => [10], 'menu_access' => []]));

        self::assertSame([], $this->repository->calls);
        self::assertSame([], $this->eventBus->getDispatchedEventClasses());
    }

    private function patch(PatchAccessGroupCommand $command): AccessGroup
    {
        return (new PatchAccessGroupCommandHandler($this->repository, new AccessGroupLinkGuard($this->repository), $this->eventBus, new MockClock()))($command);
    }
}
