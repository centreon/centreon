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

use App\Security\Application\Command\DeleteResourceAccessCommand;
use App\Security\Application\Command\DeleteResourceAccessCommandHandler;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Event\ResourceAccessDeleted;
use Symfony\Component\Clock\MockClock;

final class DeleteResourceAccessCommandHandlerTest extends ResourceAccessHandlerTestCase
{
    public function testItDeletesAResourceAccessOnceTheMembersAreTold(): void
    {
        $this->store('Operators');

        (new DeleteResourceAccessCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DeleteResourceAccessCommand(new ResourceAccessId(1), $this->actor),
        );

        self::assertSame(['refresh 1', 'delete 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(ResourceAccessDeleted::class, 1));
    }
}
