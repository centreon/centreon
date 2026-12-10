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
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\ServiceParentTypeEnum;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogActorOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogResource;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogTargetOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogTargetParentOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @implements TransformerInterface<ResolvedActivityLog, ActivityLogResource>
 */
final readonly class ActivityLogResourceTransformer implements TransformerInterface
{
    public function transform(mixed $from): ActivityLogResource
    {
        $log = $from->log;
        $parentType = $from->target->parentType;

        return new ActivityLogResource(
            id: $log->id()->value,
            date: $log->performedAt,
            action: self::shownAction($log->action),
            target: new ActivityLogTargetOutput(
                $log->target->id->value,
                $log->target->type,
                $from->target->name->value,
                $parentType instanceof ServiceParentTypeEnum ? new ActivityLogTargetParentOutput($parentType, $from->target->parentNames) : null,
            ),
            actor: $log->actor instanceof Actor ? new ActivityLogActorOutput($log->actor->id->value, $from->actorName) : null,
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
