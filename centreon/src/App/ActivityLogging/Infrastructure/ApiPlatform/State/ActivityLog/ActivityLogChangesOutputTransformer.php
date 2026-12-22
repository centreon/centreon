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

namespace App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\FieldChange;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogChangesOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogChangesTargetOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogFieldChangeOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @implements TransformerInterface<ActivityLogChanges, ActivityLogChangesOutput>
 */
final readonly class ActivityLogChangesOutputTransformer implements TransformerInterface
{
    public function transform(mixed $from): ActivityLogChangesOutput
    {
        $log = $from->log;

        return new ActivityLogChangesOutput(
            id: $log->id()->value,
            date: $log->performedAt,
            // a mass change records the same kind of change as an update: the API does not tell them apart
            action: $log->action === ActionEnum::MassChange ? ActionEnum::Update : $log->action,
            target: new ActivityLogChangesTargetOutput(
                id: $log->target->id->value,
                type: $log->target->type,
                configurationUrl: $from->configurationUrl,
            ),
            changes: array_values(array_map(
                static fn (FieldChange $change): ActivityLogFieldChangeOutput => new ActivityLogFieldChangeOutput($change->field, $change->before, $change->after),
                $from->changes->toArray(),
            )),
        );
    }
}
