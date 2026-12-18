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
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Event\LogServiceGroupEventHandler;
use App\ActivityLogging\Domain\Factory\ServiceGroupActivityLogFactory;
use PHPUnit\Framework\TestCase;
use Tests\App\ActivityLogging\Infrastructure\Double\FakeActivityLogRepository;
use Tests\App\MonitoringConfiguration\Domain\Event\ServiceGroupEvents;

final class LogServiceGroupEventHandlerTest extends TestCase
{
    public function testItWritesOneLineForACreatedGroup(): void
    {
        $repository = new FakeActivityLogRepository();
        $handler = new LogServiceGroupEventHandler($repository, new ServiceGroupActivityLogFactory());

        $handler(ServiceGroupEvents::created(id: 12));

        $lines = array_values($repository->activityLogs);
        self::assertCount(1, $lines);
        self::assertSame([ActionEnum::Add, 12], [$lines[0]->action, $lines[0]->target->id->value]);
    }

    public function testItWritesOneLineForEachChangeOfAGroup(): void
    {
        $repository = new FakeActivityLogRepository();
        $handler = new LogServiceGroupEventHandler($repository, new ServiceGroupActivityLogFactory());

        $handler(ServiceGroupEvents::updated(id: 12));
        $handler(ServiceGroupEvents::enabled(id: 12));
        $handler(ServiceGroupEvents::disabled(id: 12));

        self::assertSame(
            [[ActionEnum::Update, 12], [ActionEnum::Enable, 12], [ActionEnum::Disable, 12]],
            array_map(static fn (ActivityLog $line): array => [$line->action, $line->target->id->value], array_values($repository->activityLogs)),
        );
    }

    public function testItWritesOneLineForACopyAndOneForADeletion(): void
    {
        $repository = new FakeActivityLogRepository();
        $handler = new LogServiceGroupEventHandler($repository, new ServiceGroupActivityLogFactory());

        $handler(ServiceGroupEvents::duplicated(id: 13, sourceId: 12));
        $handler(ServiceGroupEvents::deleted(id: 12));

        self::assertSame(
            [[ActionEnum::Add, 13], [ActionEnum::Delete, 12]],
            array_map(static fn (ActivityLog $line): array => [$line->action, $line->target->id->value], array_values($repository->activityLogs)),
        );
    }
}
