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
use App\ActivityLogging\Domain\Factory\ServiceGroupActivityLogFactory;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Domain\Event\ServiceGroupEvents;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class ServiceGroupActivityLogFactoryTest extends TestCase
{
    public function testACreationIsAnAdditionOfTheGroupByItsActorWithTheFormFields(): void
    {
        $event = ServiceGroupEvents::created(id: 12, actor: TestActingUsers::restricted(7));

        $log = (new ServiceGroupActivityLogFactory())->createForCreation($event);

        self::assertSame(
            [ActionEnum::Add, 12, 'web_sg', TargetTypeEnum::ServiceGroup, 7, $event->firedAt],
            [$log->action, $log->target->id->value, $log->target->name->value, $log->target->type, $log->actor?->id->value, $log->performedAt],
        );
        self::assertSame([
            'sg_name' => 'web_sg',
            'sg_alias' => 'Web',
            'sg_comment' => 'Front',
            'geo_coords' => '48.85,2.35',
            'sg_activate' => '1',
            'sg_hServices' => '3-10,4-11',
            'sg_tServices' => '5-50',
        ], $log->details);
    }

    public function testTheRulesAreLoggedWhenTheGroupHasSome(): void
    {
        $log = (new ServiceGroupActivityLogFactory())->createForCreation(ServiceGroupEvents::created(ruleIds: [20, 21]));

        self::assertSame('20,21', $log->details['resource_access_rules'] ?? null);
    }

    public function testAnUpdateIsAChangeOfTheGroupWithTheFormFieldsAsStored(): void
    {
        $event = ServiceGroupEvents::updated(id: 12, actor: TestActingUsers::restricted(7), ruleIds: [20]);

        $log = (new ServiceGroupActivityLogFactory())->createForUpdate($event);

        self::assertSame(
            [ActionEnum::Update, 12, 'db_sg', TargetTypeEnum::ServiceGroup, 7, $event->firedAt],
            [$log->action, $log->target->id->value, $log->target->name->value, $log->target->type, $log->actor?->id->value, $log->performedAt],
        );
        self::assertSame([
            'sg_name' => 'db_sg',
            'sg_alias' => '',
            'sg_comment' => '',
            'geo_coords' => '',
            'sg_activate' => '0',
            'sg_hServices' => '3-10,4-11',
            'sg_tServices' => '5-50',
            'resource_access_rules' => '20',
        ], $log->details);
    }

    public function testAnEnablingAndADisablingCarryNoField(): void
    {
        $factory = new ServiceGroupActivityLogFactory();
        $enabled = ServiceGroupEvents::enabled(id: 12, actor: TestActingUsers::restricted(7));
        $disabled = ServiceGroupEvents::disabled(id: 12, actor: TestActingUsers::restricted(7));

        $enabling = $factory->createForEnabling($enabled);
        $disabling = $factory->createForDisabling($disabled);

        self::assertSame(
            [ActionEnum::Enable, 12, 'web_sg', TargetTypeEnum::ServiceGroup, 7, $enabled->firedAt, []],
            [$enabling->action, $enabling->target->id->value, $enabling->target->name->value, $enabling->target->type, $enabling->actor?->id->value, $enabling->performedAt, $enabling->details],
        );
        self::assertSame(
            [ActionEnum::Disable, 12, $disabled->firedAt, []],
            [$disabling->action, $disabling->target->id->value, $disabling->performedAt, $disabling->details],
        );
    }

    public function testADeletionCarriesNoField(): void
    {
        $event = ServiceGroupEvents::deleted(id: 12, actor: TestActingUsers::restricted(7));

        $log = (new ServiceGroupActivityLogFactory())->createForDeletion($event);

        self::assertSame(
            [ActionEnum::Delete, 12, 'web_sg', TargetTypeEnum::ServiceGroup, 7, $event->firedAt, []],
            [$log->action, $log->target->id->value, $log->target->name->value, $log->target->type, $log->actor?->id->value, $log->performedAt, $log->details],
        );
    }

    public function testADuplicationIsAnAdditionOfTheCopyWithItsFormFields(): void
    {
        $event = ServiceGroupEvents::duplicated(id: 13, sourceId: 12, actor: TestActingUsers::restricted(7), ruleIds: [20]);

        $log = (new ServiceGroupActivityLogFactory())->createForDuplication($event);

        self::assertSame(
            [ActionEnum::Add, 13, 'web_sg_1', TargetTypeEnum::ServiceGroup, 7, $event->firedAt],
            [$log->action, $log->target->id->value, $log->target->name->value, $log->target->type, $log->actor?->id->value, $log->performedAt],
        );
        self::assertSame([
            'sg_name' => 'web_sg_1',
            'sg_alias' => 'Web',
            'sg_comment' => 'Front',
            'geo_coords' => '48.85,2.35',
            'sg_activate' => '1',
            'sg_hServices' => '3-10,4-11',
            'sg_tServices' => '5-50',
            'resource_access_rules' => '20',
        ], $log->details);
    }
}
