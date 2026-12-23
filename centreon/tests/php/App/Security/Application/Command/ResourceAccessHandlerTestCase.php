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
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Security\Domain\Aggregate\UserId;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessConfigurationRepository;
use Tests\App\Shared\Double\EventBusSpy;

abstract class ResourceAccessHandlerTestCase extends TestCase
{
    protected FakeResourceAccessConfigurationRepository $repository;

    protected EventBusSpy $eventBus;

    protected ActingUser $actor;

    protected function setUp(): void
    {
        $this->repository = new FakeResourceAccessConfigurationRepository();
        $this->eventBus = new EventBusSpy();
        $this->actor = new ActingUser(new UserId(7), true);
    }

    /**
     * @param list<int> $accessGroupIds
     */
    final protected function store(string $name, array $accessGroupIds = [], ResourceAccessTargets $targets = new ResourceAccessTargets(), bool $isActivated = true): void
    {
        $this->repository->add(new ResourceAccess(null, new ResourceAccessName($name), 'description', 'comment', $isActivated, $accessGroupIds, $targets));
        $this->repository->calls = [];
    }
}
