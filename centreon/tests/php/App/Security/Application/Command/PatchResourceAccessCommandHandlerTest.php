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

use App\Security\Application\Command\PatchResourceAccessCommand;
use App\Security\Application\Command\PatchResourceAccessCommandHandler;
use App\Security\Application\Service\ResourceAccessLinkGuard;
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Event\ResourceAccessDisabled;
use App\Security\Domain\Event\ResourceAccessEnabled;
use App\Security\Domain\Event\ResourceAccessUpdated;
use App\Security\Domain\Exception\ResourceAccessAlreadyExistsException;
use App\Shared\Domain\Event\EventInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\MockClock;
use Tests\App\Security\Infrastructure\Double\FakeLinkedAccessGroupRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessTargetRepository;

final class PatchResourceAccessCommandHandlerTest extends ResourceAccessHandlerTestCase
{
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

    public function testAPatchRefusesTheNameOfAnotherResourceAccess(): void
    {
        $this->store('Operators');
        $this->store('Guests');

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
        $this->store('Operators', isActivated: ! $isActivated);

        $this->patch(new PatchResourceAccessCommand(new ResourceAccessId(1), $this->actor, isActivated: $isActivated));

        self::assertSame([$expectedEvent], $this->eventBus->getDispatchedEventClasses());
    }

    public function testAPatchThatChangesNothingDoesNothing(): void
    {
        $this->store('Operators', [10]);

        $this->patch(new PatchResourceAccessCommand(new ResourceAccessId(1), $this->actor, isActivated: true, accessGroupIds: [10], targetIds: ['hosts' => []]));

        self::assertSame([], $this->repository->calls);
        self::assertSame([], $this->eventBus->getDispatchedEventClasses());
    }

    public function testAChangeOfTheStatusAndOfATextIsAnUpdate(): void
    {
        $this->store('Operators');

        $this->patch(new PatchResourceAccessCommand(new ResourceAccessId(1), $this->actor, description: 'other', isActivated: false));

        self::assertSame(['refresh 1', 'update 1', 'refresh 1'], $this->repository->calls);
        self::assertSame([ResourceAccessUpdated::class], $this->eventBus->getDispatchedEventClasses());
    }

    private function patch(PatchResourceAccessCommand $command): ResourceAccess
    {
        $handler = new PatchResourceAccessCommandHandler($this->repository, new ResourceAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11]), new FakeResourceAccessTargetRepository([20, 21])), $this->eventBus, new MockClock());

        return $handler($command);
    }
}
