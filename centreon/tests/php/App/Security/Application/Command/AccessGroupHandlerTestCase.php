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

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\FakeAccessGroupConfigurationRepository;
use Tests\App\Shared\Double\EventBusSpy;

abstract class AccessGroupHandlerTestCase extends TestCase
{
    protected FakeAccessGroupConfigurationRepository $repository;

    protected EventBusSpy $eventBus;

    protected ActingUser $actor;

    protected function setUp(): void
    {
        $this->repository = new FakeAccessGroupConfigurationRepository();
        $this->repository->targetIds = [10, 11, 12];

        $this->eventBus = new EventBusSpy();
        $this->actor = new ActingUser(new UserId(7), true);
    }

    final protected function store(string $name, AccessGroupLinks $links = new AccessGroupLinks(), bool $isActivated = true): void
    {
        $this->repository->add(new AccessGroup(null, new AccessGroupName($name), 'alias', $isActivated, $links));
        $this->repository->calls = [];
    }
}
