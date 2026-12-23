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

namespace Tests\App\Security\Infrastructure\Double;

use App\Security\Domain\Aggregate\ConnectedUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Repository\AccessRulesReloadRepository;
use App\Shared\Domain\Collection;

final class FakeAccessRulesReloadRepository implements AccessRulesReloadRepository
{
    /** @var list<list<int>|null> the ids given at each refresh, null for everyone */
    public array $refreshes = [];

    public function findConnectedUsers(): Collection
    {
        return new Collection([], ConnectedUser::class);
    }

    public function refreshSessions(?Collection $userIds): void
    {
        $this->refreshes[] = $userIds instanceof Collection
            ? array_values(array_map(static fn (UserId $id): int => $id->value, $userIds->toArray()))
            : null;
    }
}
