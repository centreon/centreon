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
use App\ActivityLogging\Domain\Factory\MenuAccessActivityLogFactory;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\MenuPageRightEnum;
use App\Security\Domain\Aggregate\MenuPageRights;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Event\MenuAccessCreated;
use App\Security\Domain\Event\MenuAccessDeleted;
use App\Security\Domain\Event\MenuAccessDisabled;
use App\Security\Domain\Event\MenuAccessEnabled;
use App\Security\Domain\Event\MenuAccessEvent;
use App\Security\Domain\Event\MenuAccessUpdated;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MenuAccessActivityLogFactoryTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<MenuAccessEvent>, ActionEnum, bool}>
     */
    public static function provideEvents(): iterable
    {
        yield 'created' => [MenuAccessCreated::class, ActionEnum::Add, true];

        yield 'updated' => [MenuAccessUpdated::class, ActionEnum::Update, true];

        yield 'enabled' => [MenuAccessEnabled::class, ActionEnum::Enable, false];

        yield 'disabled' => [MenuAccessDisabled::class, ActionEnum::Disable, false];

        yield 'deleted' => [MenuAccessDeleted::class, ActionEnum::Delete, false];
    }

    /**
     * @param class-string<MenuAccessEvent> $eventClass
     */
    #[DataProvider('provideEvents')]
    public function testItLogsEachChange(string $eventClass, ActionEnum $action, bool $hasDetails): void
    {
        $menuAccess = new MenuAccess(
            new MenuAccessId(3),
            new MenuAccessName('Operators'),
            'Ops',
            'Day and night',
            true,
            [5, 4],
            new MenuPageRights([9 => MenuPageRightEnum::ReadOnly, 8 => MenuPageRightEnum::ReadWrite]),
        );
        $firedAt = new \DateTimeImmutable('2026-12-23 10:00:00');

        $log = (new MenuAccessActivityLogFactory())->create($eventClass::of($menuAccess, new ActingUser(new UserId(7), true), $firedAt));

        self::assertSame($action, $log->action);
        self::assertSame(7, $log->actor?->id->value);
        self::assertSame(3, $log->target->id->value);
        self::assertSame('Operators', $log->target->name->value);
        self::assertSame(TargetTypeEnum::MenuAccess, $log->target->type);
        self::assertSame($firedAt, $log->performedAt);
        self::assertSame(
            $hasDetails
                ? [
                    'acl_topo_name' => 'Operators',
                    'acl_topo_alias' => 'Ops',
                    'acl_topo_activate' => '1',
                    'acl_comments' => 'Day and night',
                    'acl_groups' => '4,5',
                    'acl_r_topos' => '8:read_write,9:read_only',
                ]
                : [],
            $log->details,
        );
    }
}
