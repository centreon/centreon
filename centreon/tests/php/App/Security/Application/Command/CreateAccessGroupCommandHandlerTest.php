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

use App\Security\Application\Command\CreateAccessGroupCommand;
use App\Security\Application\Command\CreateAccessGroupCommandHandler;
use App\Security\Application\Service\AccessGroupLinkGuard;
use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Event\AccessGroupCreated;
use App\Security\Domain\Exception\AccessGroupAlreadyExistsException;
use App\Security\Domain\Exception\AccessGroupLinkTargetNotFoundException;
use Symfony\Component\Clock\MockClock;

final class CreateAccessGroupCommandHandlerTest extends AccessGroupHandlerTestCase
{
    public function testItCreatesAGroupWithItsLinks(): void
    {
        $group = $this->create('Night shift', new AccessGroupLinks(['contact' => [11, 10, 11]]));

        self::assertSame([10, 11], $group->links->of(AccessGroupLinkTypeEnum::Contact));
        self::assertSame(['add 1', 'refresh 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(AccessGroupCreated::class, 1));
    }

    public function testItRefusesANameAlreadyTaken(): void
    {
        $this->store('Night shift');

        $this->expectException(AccessGroupAlreadyExistsException::class);

        $this->create('Night shift');
    }

    public function testItRefusesALinkToAnUnknownEntityOnItsField(): void
    {
        try {
            $this->create('Night shift', new AccessGroupLinks(['menu_access' => [10, 98, 99]]));
            self::fail('The unknown menu accesses should be refused.');
        } catch (AccessGroupLinkTargetNotFoundException $exception) {
            self::assertSame(['menuAccessIds' => [98, 99]], $exception->criteria);
        }

        self::assertSame([], $this->repository->calls);
    }

    private function create(string $name, AccessGroupLinks $links = new AccessGroupLinks()): AccessGroup
    {
        $handler = new CreateAccessGroupCommandHandler($this->repository, new AccessGroupLinkGuard($this->repository), $this->eventBus, new MockClock());

        return $handler(new CreateAccessGroupCommand(new AccessGroupName($name), 'alias', $this->actor, links: $links));
    }
}
