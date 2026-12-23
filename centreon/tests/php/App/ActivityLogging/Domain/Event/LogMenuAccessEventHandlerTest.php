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
use App\ActivityLogging\Domain\Event\LogMenuAccessEventHandler;
use App\ActivityLogging\Domain\Factory\MenuAccessActivityLogFactory;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Event\MenuAccessCreated;
use PHPUnit\Framework\TestCase;
use Tests\App\ActivityLogging\Infrastructure\Double\FakeActivityLogRepository;

final class LogMenuAccessEventHandlerTest extends TestCase
{
    public function testItWritesOneLineForACreatedMenuAccess(): void
    {
        $repository = new FakeActivityLogRepository();
        $handler = new LogMenuAccessEventHandler($repository, new MenuAccessActivityLogFactory());
        $menuAccess = new MenuAccess(new MenuAccessId(12), new MenuAccessName('Operators'));

        $handler(MenuAccessCreated::of($menuAccess, new ActingUser(new UserId(7), true), new \DateTimeImmutable('2026-12-23 10:00:00')));

        $lines = array_values($repository->activityLogs);
        self::assertCount(1, $lines);
        self::assertSame([ActionEnum::Add, 12], [$lines[0]->action, $lines[0]->target->id->value]);
    }
}
