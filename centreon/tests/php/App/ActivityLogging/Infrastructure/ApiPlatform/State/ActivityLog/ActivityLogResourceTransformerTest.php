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

namespace Tests\App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActivityLogId;
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\ResolvedTarget;
use App\ActivityLogging\Domain\Aggregate\ServiceParentTypeEnum;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogActorOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogResource;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogTargetOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogTargetParentOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ActivityLogResourceTransformer;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ResolvedActivityLog;
use PHPUnit\Framework\TestCase;

final class ActivityLogResourceTransformerTest extends TestCase
{
    public function testItRendersTheLogWithItsResolvedTargetAndActorName(): void
    {
        $performedAt = new \DateTimeImmutable('2026-11-26T14:55:00+01:00');
        $resolved = new ResolvedActivityLog(
            $this->log($performedAt, new Actor(new ActorId(3))),
            new ResolvedTarget(new TargetName('cpu'), ServiceParentTypeEnum::Host, ['srv1']),
            'admin',
        );

        self::assertEquals(
            new ActivityLogResource(
                id: 42,
                date: $performedAt,
                action: ActionEnum::Update,
                target: new ActivityLogTargetOutput(7, TargetTypeEnum::Service, 'cpu', new ActivityLogTargetParentOutput(ServiceParentTypeEnum::Host, ['srv1'])),
                actor: new ActivityLogActorOutput(3, 'admin'),
            ),
            (new ActivityLogResourceTransformer())->transform($resolved),
        );
    }

    public function testATargetWithoutParentAndADeletedActorHaveNoParentAndNoName(): void
    {
        $resource = (new ActivityLogResourceTransformer())->transform(
            new ResolvedActivityLog($this->log(new \DateTimeImmutable(), new Actor(new ActorId(3))), new ResolvedTarget(new TargetName('srv1/cpu'))),
        );

        self::assertEquals(new ActivityLogTargetOutput(7, TargetTypeEnum::Service, 'srv1/cpu'), $resource->target);
        self::assertEquals(new ActivityLogActorOutput(3), $resource->actor);
    }

    public function testItShowsAMassChangeAsAnUpdate(): void
    {
        self::assertSame(ActionEnum::Update, (new ActivityLogResourceTransformer())->transform($this->resolved($this->log(new \DateTimeImmutable(), null, ActionEnum::MassChange)))->action);
    }

    public function testASystemChangeHasNoActor(): void
    {
        self::assertNull((new ActivityLogResourceTransformer())->transform($this->resolved($this->log(new \DateTimeImmutable(), null)))->actor);
    }

    private function resolved(ActivityLog $log): ResolvedActivityLog
    {
        return new ResolvedActivityLog($log, new ResolvedTarget($log->target->name));
    }

    private function log(\DateTimeImmutable $performedAt, ?Actor $actor, ActionEnum $action = ActionEnum::Update): ActivityLog
    {
        return new ActivityLog(
            id: new ActivityLogId(42),
            action: $action,
            actor: $actor,
            target: new Target(new TargetId(7), new TargetName('srv1/cpu'), TargetTypeEnum::Service),
            performedAt: $performedAt,
        );
    }
}
