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

use App\Security\Application\Command\DuplicateResourceAccessesCommand;
use App\Security\Application\Command\DuplicateResourceAccessesCommandHandler;
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Security\Domain\Event\ResourceAccessCreated;
use App\Shared\Domain\Collection;
use Symfony\Component\Clock\MockClock;

final class DuplicateResourceAccessesCommandHandlerTest extends ResourceAccessHandlerTestCase
{
    public function testItDuplicatesUnderTheFirstFreeNames(): void
    {
        $targets = new ResourceAccessTargets(['hosts' => [20]], ['host_groups' => true]);
        $this->store('Operators', [10], $targets);
        $this->store('Operators_1');
        $this->store(str_repeat('n', ResourceAccessName::MAX_LENGTH));

        $result = (new DuplicateResourceAccessesCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DuplicateResourceAccessesCommand(
                new Collection([new ResourceAccessId(1), new ResourceAccessId(1), new ResourceAccessId(3), new ResourceAccessId(404)], ResourceAccessId::class),
                $this->actor,
                2,
            ),
        );

        self::assertSame(
            ['Operators_2', 'Operators_3'],
            array_map(static fn (ResourceAccess $copy): string => $copy->name->value, $result->copies->toArray()),
        );
        foreach ($result->copies as $copy) {
            self::assertSame(['description', [10], $targets], [$copy->description, $copy->accessGroupIds, $copy->targets]);
        }
        self::assertSame(['add 4', 'copy links of 1', 'refresh 4', 'add 5', 'copy links of 1', 'refresh 5'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(ResourceAccessCreated::class, 2));
        self::assertSame([404], $result->missingIds);
        self::assertSame([3], $result->nameTooLongIds);
    }
}
