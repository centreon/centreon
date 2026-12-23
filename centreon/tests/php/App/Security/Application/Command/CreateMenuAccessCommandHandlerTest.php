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
use App\Security\Application\Service\MenuAccessLinkGuard;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\MenuPageRightEnum;
use App\Security\Domain\Aggregate\MenuPageRights;
use App\Security\Domain\Event\MenuAccessCreated;
use App\Security\Domain\Exception\MenuAccessAlreadyExistsException;
use App\Security\Domain\Exception\MenuAccessLinkNotFoundException;
use Symfony\Component\Clock\MockClock;
use Tests\App\Security\Infrastructure\Double\FakeLinkedAccessGroupRepository;

final class CreateMenuAccessCommandHandlerTest extends MenuAccessHandlerTestCase
{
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

    /**
     * @param list<int> $accessGroupIds
     */
    private function create(string $name, array $accessGroupIds = [], MenuPageRights $rights = new MenuPageRights()): MenuAccess
    {
        $handler = new CreateMenuAccessCommandHandler($this->repository, new MenuAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11]), $this->repository), $this->eventBus, new MockClock());

        return $handler(new CreateMenuAccessCommand(new MenuAccessName($name), $this->actor, accessGroupIds: $accessGroupIds, pageRights: $rights));
    }
}
