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
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogActorOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogResource;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogTargetOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * The log as recorded: the target keeps its logged name and has no parent, the actor has no name, a mass change
 * is shown as an update.
 *
 * @implements TransformerInterface<ActivityLog, ActivityLogResource>
 */
final readonly class ActivityLogResourceTransformer implements TransformerInterface
{
    public function transform(mixed $from): ActivityLogResource
    {
        return new ActivityLogResource(
            id: $from->id()->value,
            date: $from->performedAt,
            action: self::shownAction($from->action),
            target: new ActivityLogTargetOutput($from->target->id->value, $from->target->type, $from->target->name->value),
            actor: $from->actor instanceof Actor ? new ActivityLogActorOutput($from->actor->id->value) : null,
        );
    }

    /**
     * A mass change records the same kind of change as an update: the API does not tell them apart.
     */
    public static function shownAction(ActionEnum $action): ActionEnum
    {
        return $action === ActionEnum::MassChange ? ActionEnum::Update : $action;
    }
}
