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

use App\Security\Application\Command\DuplicateAccessGroupsCommand;
use App\Security\Application\Command\DuplicateAccessGroupsCommandHandler;
use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Event\AccessGroupCreated;
use App\Shared\Domain\Collection;
use Symfony\Component\Clock\MockClock;

final class DuplicateAccessGroupsCommandHandlerTest extends AccessGroupHandlerTestCase
{
    public function testItDuplicatesGroupsUnderTheFirstFreeNames(): void
    {
        $links = new AccessGroupLinks(['resource_access' => [10]]);
        $this->store('Night shift', $links);
        $this->store('Night shift_1');
        $this->store(str_repeat('n', AccessGroupName::MAX_LENGTH));

        $result = (new DuplicateAccessGroupsCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DuplicateAccessGroupsCommand(
                new Collection([new AccessGroupId(1), new AccessGroupId(3), new AccessGroupId(404)], AccessGroupId::class),
                $this->actor,
                2,
            )
        );

        self::assertSame(
            ['Night shift_2', 'Night shift_3'],
            array_map(static fn (AccessGroup $copy): string => $copy->name->value, $result->copies->toArray()),
        );
        self::assertEquals([$links, $links], array_map(static fn (AccessGroup $copy): AccessGroupLinks => $copy->links, $result->copies->toArray()));
        self::assertSame(
            ['add 4', 'copy links of 1', 'refresh 4', 'add 5', 'copy links of 1', 'refresh 5'],
            array_slice($this->repository->calls, -6),
        );
        self::assertSame([404], $result->missingIds);
        self::assertSame([3], $result->nameTooLongIds);
        self::assertTrue($this->eventBus->shouldHaveDispatched(AccessGroupCreated::class, 2));
    }
}
