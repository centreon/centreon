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

use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Model\Session\UserSession;
use App\Security\Domain\Repository\UserSessionRepository;
use App\Shared\Domain\Collection;

final class FakeUserSessionRepository implements UserSessionRepository
{
    /** @var list<UserSession> */
    public array $sessions = [];

    public function __construct(private readonly ?OperationJournal $journal = null)
    {
    }

    public function add(UserSession $session): void
    {
        $this->sessions[] = $session;
    }

    public function findAll(): Collection
    {
        return new Collection($this->sessions, UserSession::class);
    }

    public function deleteByUser(UserId $userId): int
    {
        $count = count($this->sessions);
        $this->sessions = array_values(array_filter(
            $this->sessions,
            static fn (UserSession $session): bool => $session->user->id->value !== $userId->value,
        ));
        $this->journal?->record("delete the sessions of {$userId->value}");

        return $count - count($this->sessions);
    }
}
