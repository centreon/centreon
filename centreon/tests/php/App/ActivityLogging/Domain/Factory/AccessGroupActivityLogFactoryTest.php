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
use App\ActivityLogging\Domain\Factory\AccessGroupActivityLogFactory;
use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Event\AccessGroupCreated;
use App\Security\Domain\Event\AccessGroupDeleted;
use App\Security\Domain\Event\AccessGroupDisabled;
use App\Security\Domain\Event\AccessGroupEnabled;
use App\Security\Domain\Event\AccessGroupEvent;
use App\Security\Domain\Event\AccessGroupUpdated;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccessGroupActivityLogFactoryTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<AccessGroupEvent>, ActionEnum, bool}>
     */
    public static function provideEvents(): iterable
    {
        yield 'created' => [AccessGroupCreated::class, ActionEnum::Add, true];

        yield 'updated' => [AccessGroupUpdated::class, ActionEnum::Update, true];

        yield 'enabled' => [AccessGroupEnabled::class, ActionEnum::Enable, false];

        yield 'disabled' => [AccessGroupDisabled::class, ActionEnum::Disable, false];

        yield 'deleted' => [AccessGroupDeleted::class, ActionEnum::Delete, false];
    }

    /**
     * @param class-string<AccessGroupEvent> $eventClass
     */
    #[DataProvider('provideEvents')]
    public function testItLogsEachChange(string $eventClass, ActionEnum $action, bool $hasDetails): void
    {
        $group = new AccessGroup(
            new AccessGroupId(3),
            new AccessGroupName('Night shift'),
            'Night',
            true,
            new AccessGroupLinks(['contact' => [5, 4], 'menu_access' => [9]]),
        );
        $firedAt = new \DateTimeImmutable('2026-12-23 10:00:00');

        $log = (new AccessGroupActivityLogFactory())->create($eventClass::of($group, new ActingUser(new UserId(7), true), $firedAt));

        self::assertSame($action, $log->action);
        self::assertSame(7, $log->actor?->id->value);
        self::assertSame(3, $log->target->id->value);
        self::assertSame('Night shift', $log->target->name->value);
        self::assertSame(TargetTypeEnum::AccessGroup, $log->target->type);
        self::assertSame($firedAt, $log->performedAt);
        self::assertSame(
            $hasDetails
                ? [
                    'acl_group_name' => 'Night shift',
                    'acl_group_alias' => 'Night',
                    'acl_group_activate' => '1',
                    'cg_contacts' => '4,5',
                    'cg_contactGroups' => '',
                    'menuAccess' => '9',
                    'actionAccess' => '',
                    'resourceAccess' => '',
                ]
                : [],
            $log->details,
        );
    }
}
