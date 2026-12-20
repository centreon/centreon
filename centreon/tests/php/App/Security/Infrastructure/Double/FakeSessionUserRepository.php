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
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Repository\SessionUserRepository;

final class FakeSessionUserRepository implements SessionUserRepository
{
    /** @var array<int, SessionUser> */
    public array $users = [];

    /** @var list<int> */
    public array $synchronizationsRequired = [];

    public function __construct(private readonly ?OperationJournal $journal = null)
    {
    }

    public function add(SessionUser $user): void
    {
        $this->users[$user->id->value] = $user;
    }

    public function find(UserId $userId): ?SessionUser
    {
        return $this->users[$userId->value] ?? null;
    }

    public function requireLdapSynchronization(UserId $userId): void
    {
        $this->synchronizationsRequired[] = $userId->value;
        $this->journal?->record("require LDAP synchronization of {$userId->value}");
    }
}
