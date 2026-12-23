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

use App\Security\Application\Command\DuplicateActionAccessesCommand;
use App\Security\Application\Command\DuplicateActionAccessesCommandHandler;
use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Event\ActionAccessCreated;
use App\Shared\Domain\Collection;
use Symfony\Component\Clock\MockClock;

final class DuplicateActionAccessesCommandHandlerTest extends ActionAccessHandlerTestCase
{
    public function testItDuplicatesUnderTheFirstFreeNames(): void
    {
        $actions = [AccessActionEnum::TopCounter];
        $this->store('Operators', [10], $actions);
        $this->store('Operators_1');
        $this->store(str_repeat('n', ActionAccessName::MAX_LENGTH));

        $result = (new DuplicateActionAccessesCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DuplicateActionAccessesCommand(
                new Collection([new ActionAccessId(1), new ActionAccessId(1), new ActionAccessId(3), new ActionAccessId(404)], ActionAccessId::class),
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
        self::assertSame(['add 4', 'copy links of 1', 'refresh 4', 'add 5', 'copy links of 1', 'refresh 5'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(ActionAccessCreated::class, 2));
        self::assertSame([404], $result->missingIds);
        self::assertSame([3], $result->nameTooLongIds);
    }
}
