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

namespace Tests\App\ActivityLogging\Domain\Factory;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Factory\ActionAccessActivityLogFactory;
use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Event\ActionAccessCreated;
use App\Security\Domain\Event\ActionAccessDeleted;
use App\Security\Domain\Event\ActionAccessDisabled;
use App\Security\Domain\Event\ActionAccessEnabled;
use App\Security\Domain\Event\ActionAccessEvent;
use App\Security\Domain\Event\ActionAccessUpdated;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActionAccessActivityLogFactoryTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<ActionAccessEvent>, ActionEnum, bool}>
     */
    public static function provideEvents(): iterable
    {
        yield 'created' => [ActionAccessCreated::class, ActionEnum::Add, true];

        yield 'updated' => [ActionAccessUpdated::class, ActionEnum::Update, true];

        yield 'enabled' => [ActionAccessEnabled::class, ActionEnum::Enable, false];

        yield 'disabled' => [ActionAccessDisabled::class, ActionEnum::Disable, false];

        yield 'deleted' => [ActionAccessDeleted::class, ActionEnum::Delete, false];
    }

    /**
     * @param class-string<ActionAccessEvent> $eventClass
     */
    #[DataProvider('provideEvents')]
    public function testItLogsEachChange(string $eventClass, ActionEnum $action, bool $hasDetails): void
    {
        $actionAccess = new ActionAccess(
            new ActionAccessId(3),
            new ActionAccessName('Operators'),
            'Ops',
            true,
            [5, 4],
            [AccessActionEnum::HostComment, AccessActionEnum::TopCounter],
        );
        $firedAt = new \DateTimeImmutable('2026-12-23 10:00:00');

        $log = (new ActionAccessActivityLogFactory())->create($eventClass::of($actionAccess, new ActingUser(new UserId(7), true), $firedAt));

        self::assertSame($action, $log->action);
        self::assertSame(7, $log->actor?->id->value);
        self::assertSame(3, $log->target->id->value);
        self::assertSame('Operators', $log->target->name->value);
        self::assertSame(TargetTypeEnum::ActionAccess, $log->target->type);
        self::assertSame($firedAt, $log->performedAt);
        self::assertSame(
            $hasDetails
                ? [
                    'acl_action_name' => 'Operators',
                    'acl_action_description' => 'Ops',
                    'acl_action_activate' => '1',
                    'acl_groups' => '4,5',
                    'actions' => 'top_counter,host_comment',
                ]
                : [],
            $log->details,
        );
    }
}
