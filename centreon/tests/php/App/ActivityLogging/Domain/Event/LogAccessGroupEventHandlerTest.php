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

namespace Tests\App\ActivityLogging\Domain\Event;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Event\LogAccessGroupEventHandler;
use App\ActivityLogging\Domain\Factory\AccessGroupActivityLogFactory;
use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Event\AccessGroupCreated;
use PHPUnit\Framework\TestCase;
use Tests\App\ActivityLogging\Infrastructure\Double\FakeActivityLogRepository;

final class LogAccessGroupEventHandlerTest extends TestCase
{
    public function testItWritesOneLineForACreatedGroup(): void
    {
        $repository = new FakeActivityLogRepository();
        $handler = new LogAccessGroupEventHandler($repository, new AccessGroupActivityLogFactory());
        $group = new AccessGroup(new AccessGroupId(12), new AccessGroupName('Night shift'), 'Night');

        $handler(AccessGroupCreated::of($group, new ActingUser(new UserId(7), true), new \DateTimeImmutable('2026-12-23 10:00:00')));

        $lines = array_values($repository->activityLogs);
        self::assertCount(1, $lines);
        self::assertSame([ActionEnum::Add, 12], [$lines[0]->action, $lines[0]->target->id->value]);
    }
}
