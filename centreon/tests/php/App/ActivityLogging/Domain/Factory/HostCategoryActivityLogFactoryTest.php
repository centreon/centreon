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
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Factory\HostCategoryActivityLogFactory;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;

final class HostCategoryActivityLogFactoryTest extends TestCase
{
    public function testItLogsTheCategoryWithTheLegacyFormFields(): void
    {
        $firedAt = new \DateTimeImmutable('2026-12-30T10:00:00+00:00');
        $category = new HostCategory(
            id: new HostCategoryId(12),
            name: new HostCategoryName('linux'),
            alias: new HostCategoryAlias('Linux servers'),
            comment: new HostCategoryComment('Front'),
            isActivated: false,
            hostIds: new Collection([new HostId(3), new HostId(4)], HostId::class),
            hostTemplateIds: new Collection([new HostTemplateId(7)], HostTemplateId::class),
        );

        $log = new HostCategoryActivityLogFactory()->create(ActionEnum::Add, $category, new Actor(new ActorId(5)), $firedAt);

        self::assertSame(
            [ActionEnum::Add, 12, 'linux', TargetTypeEnum::HostCategory, 5, $firedAt],
            [$log->action, $log->target->id->value, $log->target->name->value, $log->target->type, $log->actor?->id->value, $log->performedAt],
        );
        self::assertSame([
            'hc_name' => 'linux',
            'hc_alias' => 'Linux servers',
            'hc_comment' => 'Front',
            'hc_activate' => '0',
            'hc_hosts' => '3,4',
            'hc_hostsTemplate' => '7',
        ], $log->details);
    }

    public function testItLogsAnAbsentAliasCommentAndLinksAsEmpty(): void
    {
        $category = new HostCategory(new HostCategoryId(12), new HostCategoryName('linux'));

        $log = new HostCategoryActivityLogFactory()->create(ActionEnum::Add, $category, new Actor(new ActorId(5)), new \DateTimeImmutable());

        self::assertSame([
            'hc_name' => 'linux',
            'hc_alias' => '',
            'hc_comment' => '',
            'hc_activate' => '1',
            'hc_hosts' => '',
            'hc_hostsTemplate' => '',
        ], $log->details);
    }

    public function testEnablingOrDisablingLogsTheBareAction(): void
    {
        $category = new HostCategory(new HostCategoryId(12), new HostCategoryName('linux'));

        foreach ([ActionEnum::Enable, ActionEnum::Disable] as $action) {
            $log = new HostCategoryActivityLogFactory()->create($action, $category, new Actor(new ActorId(5)), new \DateTimeImmutable());

            self::assertSame($action, $log->action);
            self::assertSame([], $log->details);
        }
    }
}
