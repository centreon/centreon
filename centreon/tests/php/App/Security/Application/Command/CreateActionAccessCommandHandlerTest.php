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
use App\Security\Application\Service\ActionAccessLinkGuard;
use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Event\ActionAccessCreated;
use App\Security\Domain\Exception\ActionAccessAlreadyExistsException;
use App\Security\Domain\Exception\ActionAccessLinkNotFoundException;
use Symfony\Component\Clock\MockClock;
use Tests\App\Security\Infrastructure\Double\FakeAccessActionRepository;
use Tests\App\Security\Infrastructure\Double\FakeLinkedAccessGroupRepository;

final class CreateActionAccessCommandHandlerTest extends ActionAccessHandlerTestCase
{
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

    public function testItRefusesAnActionThePlatformDoesNotHave(): void
    {
        $this->expectExceptionObject(ActionAccessLinkNotFoundException::forActions([AccessActionEnum::HostChecks]));

        $this->create('Operators', actions: [AccessActionEnum::TopCounter, AccessActionEnum::HostChecks]);
    }

    /**
     * @param list<int> $accessGroupIds
     * @param list<AccessActionEnum> $actions
     */
    private function create(string $name, array $accessGroupIds = [], array $actions = []): ActionAccess
    {
        $handler = new CreateActionAccessCommandHandler($this->repository, new ActionAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11]), new FakeAccessActionRepository()), $this->eventBus, new MockClock());

        return $handler(new CreateActionAccessCommand(new ActionAccessName($name), $this->actor, accessGroupIds: $accessGroupIds, actions: $actions));
    }
}
