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
use App\ActivityLogging\Domain\Event\LogActionAccessEventHandler;
use App\ActivityLogging\Domain\Factory\ActionAccessActivityLogFactory;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Event\ActionAccessCreated;
use PHPUnit\Framework\TestCase;
use Tests\App\ActivityLogging\Infrastructure\Double\FakeActivityLogRepository;

final class LogActionAccessEventHandlerTest extends TestCase
{
    public function testItWritesOneLineForACreatedActionAccess(): void
    {
        $repository = new FakeActivityLogRepository();
        $handler = new LogActionAccessEventHandler($repository, new ActionAccessActivityLogFactory());
        $actionAccess = new ActionAccess(new ActionAccessId(12), new ActionAccessName('Operators'));

        $handler(ActionAccessCreated::of($actionAccess, new ActingUser(new UserId(7), true), new \DateTimeImmutable('2026-12-23 10:00:00')));

        $lines = array_values($repository->activityLogs);
        self::assertCount(1, $lines);
        self::assertSame([ActionEnum::Add, 12], [$lines[0]->action, $lines[0]->target->id->value]);
    }
}
