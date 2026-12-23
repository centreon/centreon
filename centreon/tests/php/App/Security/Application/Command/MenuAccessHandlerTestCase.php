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

use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\MenuPageRights;
use App\Security\Domain\Aggregate\UserId;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\FakeMenuAccessRepository;
use Tests\App\Shared\Double\EventBusSpy;

abstract class MenuAccessHandlerTestCase extends TestCase
{
    protected FakeMenuAccessRepository $repository;

    protected EventBusSpy $eventBus;

    protected ActingUser $actor;

    protected function setUp(): void
    {
        $this->repository = new FakeMenuAccessRepository(pageIds: [20, 21]);
        $this->eventBus = new EventBusSpy();
        $this->actor = new ActingUser(new UserId(7), true);
    }

    /**
     * @param list<int> $accessGroupIds
     */
    final protected function store(string $name, array $accessGroupIds = [], MenuPageRights $rights = new MenuPageRights(), bool $isActivated = true): void
    {
        $this->repository->add(new MenuAccess(null, new MenuAccessName($name), 'alias', 'comment', $isActivated, $accessGroupIds, $rights));
        $this->repository->calls = [];
    }
}
