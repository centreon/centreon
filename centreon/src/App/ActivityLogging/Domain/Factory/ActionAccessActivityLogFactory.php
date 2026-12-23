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

namespace App\ActivityLogging\Domain\Factory;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Event\ActionAccessCreated;
use App\Security\Domain\Event\ActionAccessDeleted;
use App\Security\Domain\Event\ActionAccessDisabled;
use App\Security\Domain\Event\ActionAccessEnabled;
use App\Security\Domain\Event\ActionAccessEvent;
use App\Security\Domain\Event\ActionAccessUpdated;

/**
 * Action access events carry their values, not the aggregate.
 */
final readonly class ActionAccessActivityLogFactory
{
    public function create(ActionAccessEvent $event): ActivityLog
    {
        $action = match (true) {
            $event instanceof ActionAccessCreated => ActionEnum::Add,
            $event instanceof ActionAccessUpdated => ActionEnum::Update,
            $event instanceof ActionAccessEnabled => ActionEnum::Enable,
            $event instanceof ActionAccessDisabled => ActionEnum::Disable,
            $event instanceof ActionAccessDeleted => ActionEnum::Delete,
            default => throw new \LogicException(sprintf('No activity log action for "%s".', $event::class)),
        };

        return new ActivityLog(
            id: null,
            action: $action,
            actor: new Actor(id: new ActorId($event->actor->userId->value)),
            target: new Target(
                id: new TargetId($event->id->value),
                name: new TargetName($event->name->value),
                type: TargetTypeEnum::ActionAccess,
            ),
            performedAt: $event->firedAt,
            details: in_array($action, [ActionEnum::Add, ActionEnum::Update], true) ? $this->details($event) : [],
        );
    }

    /**
     * By legacy key and in legacy format, but for the actions: legacy logs one key for each.
     *
     * @return array<string, string>
     */
    private function details(ActionAccessEvent $event): array
    {
        return [
            'acl_action_name' => $event->name->value,
            'acl_action_description' => $event->description,
            'acl_action_activate' => $event->isActivated ? '1' : '0',
            'acl_groups' => implode(',', $event->accessGroupIds),
            'actions' => implode(',', array_map(static fn (AccessActionEnum $action): string => $action->value, $event->actions)),
        ];
    }
}
