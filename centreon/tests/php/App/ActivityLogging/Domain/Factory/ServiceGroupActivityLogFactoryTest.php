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
}
