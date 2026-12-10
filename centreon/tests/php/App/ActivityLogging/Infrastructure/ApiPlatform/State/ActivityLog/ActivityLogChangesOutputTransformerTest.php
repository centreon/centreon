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
use App\ActivityLogging\Domain\Aggregate\FieldChange;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogChangesOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogChangesTargetOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogFieldChangeOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ActivityLogChanges;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ActivityLogChangesOutputTransformer;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;

final class ActivityLogChangesOutputTransformerTest extends TestCase
{
    public function testItRendersTheLogItsTargetPageAndItsChangesInOrder(): void
    {
        $performedAt = new \DateTimeImmutable('2026-11-26T14:55:00+01:00');
        $changes = new Collection([new FieldChange('command_line', 'v1', 'v2'), new FieldChange('command_type', null, '2')], FieldChange::class);

        self::assertEquals(
            new ActivityLogChangesOutput(
                id: 42,
                date: $performedAt,
                action: ActionEnum::Update,
                target: new ActivityLogChangesTargetOutput(7, TargetTypeEnum::Command, '/configuration/commands?mode=edit&id=7'),
                changes: [new ActivityLogFieldChangeOutput('command_line', 'v1', 'v2'), new ActivityLogFieldChangeOutput('command_type', null, '2')],
            ),
            (new ActivityLogChangesOutputTransformer())->transform(
                new ActivityLogChanges($this->log(ActionEnum::Update, $performedAt), $changes, '/configuration/commands?mode=edit&id=7'),
            ),
        );
    }

    public function testATargetWithoutPageHasNoUrl(): void
    {
        $output = (new ActivityLogChangesOutputTransformer())->transform(
            new ActivityLogChanges($this->log(ActionEnum::Add), new Collection([], FieldChange::class)),
        );

        self::assertEquals(new ActivityLogChangesTargetOutput(7, TargetTypeEnum::Command), $output->target);
        self::assertSame([], $output->changes);
    }

    public function testItShowsAMassChangeAsAnUpdate(): void
    {
        $output = (new ActivityLogChangesOutputTransformer())->transform(
            new ActivityLogChanges($this->log(ActionEnum::MassChange), new Collection([], FieldChange::class)),
        );

        self::assertSame(ActionEnum::Update, $output->action);
    }

    private function log(ActionEnum $action, ?\DateTimeImmutable $performedAt = null): ActivityLog
    {
        return new ActivityLog(
            id: new ActivityLogId(42),
            action: $action,
            actor: null,
            target: new Target(new TargetId(7), new TargetName('check_ping'), TargetTypeEnum::Command),
            performedAt: $performedAt ?? new \DateTimeImmutable(),
        );
    }
}
