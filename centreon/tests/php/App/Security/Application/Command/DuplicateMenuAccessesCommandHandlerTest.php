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

use App\Security\Application\Command\DuplicateMenuAccessesCommand;
use App\Security\Application\Command\DuplicateMenuAccessesCommandHandler;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\MenuPageRightEnum;
use App\Security\Domain\Aggregate\MenuPageRights;
use App\Security\Domain\Event\MenuAccessCreated;
use App\Shared\Domain\Collection;
use Symfony\Component\Clock\MockClock;

final class DuplicateMenuAccessesCommandHandlerTest extends MenuAccessHandlerTestCase
{
    public function testItDuplicatesUnderTheFirstFreeNames(): void
    {
        $rights = new MenuPageRights([20 => MenuPageRightEnum::ReadOnly]);
        $this->store('Operators', [10], $rights);
        $this->store('Operators_1');
        $this->store(str_repeat('n', MenuAccessName::MAX_LENGTH));

        $result = (new DuplicateMenuAccessesCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DuplicateMenuAccessesCommand(
                new Collection([new MenuAccessId(1), new MenuAccessId(1), new MenuAccessId(3), new MenuAccessId(404)], MenuAccessId::class),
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
        self::assertSame(['add 4', 'copy links of 1', 'refresh 4', 'add 5', 'copy links of 1', 'refresh 5'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(MenuAccessCreated::class, 2));
        self::assertSame([404], $result->missingIds);
        self::assertSame([3], $result->nameTooLongIds);
    }
}
