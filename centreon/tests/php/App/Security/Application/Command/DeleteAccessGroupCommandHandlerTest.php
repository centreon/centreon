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

use App\Security\Application\Command\DeleteAccessGroupCommand;
use App\Security\Application\Command\DeleteAccessGroupCommandHandler;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Event\AccessGroupDeleted;
use App\Security\Domain\Exception\AccessGroupNotFoundException;
use Symfony\Component\Clock\MockClock;

final class DeleteAccessGroupCommandHandlerTest extends AccessGroupHandlerTestCase
{
    public function testItDeletesAGroupOnceItsMembersAreTold(): void
    {
        $this->store('Night shift');

        $this->delete(1);

        self::assertSame(['refresh 1', 'delete 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(AccessGroupDeleted::class, 1));
    }

    public function testItCannotDeleteAnUnknownGroup(): void
    {
        $this->expectException(AccessGroupNotFoundException::class);

        $this->delete(404);
    }

    private function delete(int $id): void
    {
        (new DeleteAccessGroupCommandHandler($this->repository, $this->eventBus, new MockClock()))(
            new DeleteAccessGroupCommand(new AccessGroupId($id), $this->actor),
        );
    }
}
