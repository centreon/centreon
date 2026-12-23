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
use App\ActivityLogging\Domain\Factory\ResourceAccessActivityLogFactory;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Event\ResourceAccessCreated;
use App\Security\Domain\Event\ResourceAccessDeleted;
use App\Security\Domain\Event\ResourceAccessDisabled;
use App\Security\Domain\Event\ResourceAccessEnabled;
use App\Security\Domain\Event\ResourceAccessEvent;
use App\Security\Domain\Event\ResourceAccessUpdated;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResourceAccessActivityLogFactoryTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<ResourceAccessEvent>, ActionEnum, bool}>
     */
    public static function provideEvents(): iterable
    {
        yield 'created' => [ResourceAccessCreated::class, ActionEnum::Add, true];

        yield 'updated' => [ResourceAccessUpdated::class, ActionEnum::Update, true];

        yield 'enabled' => [ResourceAccessEnabled::class, ActionEnum::Enable, false];

        yield 'disabled' => [ResourceAccessDisabled::class, ActionEnum::Disable, false];

        yield 'deleted' => [ResourceAccessDeleted::class, ActionEnum::Delete, false];
    }

    /**
     * @param class-string<ResourceAccessEvent> $eventClass
     */
    #[DataProvider('provideEvents')]
    public function testItLogsEachChange(string $eventClass, ActionEnum $action, bool $hasDetails): void
    {
        $resourceAccess = new ResourceAccess(
            new ResourceAccessId(3),
            new ResourceAccessName('Operators'),
            'Ops',
            'Nights',
            true,
            [5, 4],
            new ResourceAccessTargets(['host_groups' => [9, 8], 'pollers' => [1]], ['hosts' => true]),
        );
        $firedAt = new \DateTimeImmutable('2026-12-23 10:00:00');

        $log = (new ResourceAccessActivityLogFactory())->create($eventClass::of($resourceAccess, new ActingUser(new UserId(7), true), $firedAt));

        self::assertSame($action, $log->action);
        self::assertSame(7, $log->actor?->id->value);
        self::assertSame(3, $log->target->id->value);
        self::assertSame('Operators', $log->target->name->value);
        self::assertSame(TargetTypeEnum::ResourceAccess, $log->target->type);
        self::assertSame($firedAt, $log->performedAt);
        self::assertSame(
            $hasDetails
                ? [
                    'acl_res_name' => 'Operators',
                    'acl_res_alias' => 'Ops',
                    'acl_res_comment' => 'Nights',
                    'acl_res_activate' => '1',
                    'acl_groups' => '4,5',
                    'all_hosts' => '1',
                    'acl_hosts' => '',
                    'all_hostgroups' => '0',
                    'acl_hostgroup' => '8,9',
                    'acl_hostexclude' => '',
                    'all_servicegroups' => '0',
                    'acl_sg' => '',
                    'acl_meta' => '',
                    'all_image_folders' => '0',
                    'acl_image_folder' => '',
                    'acl_pollers' => '1',
                    'acl_hc' => '',
                    'acl_sc' => '',
                ]
                : [],
            $log->details,
        );
    }
}
