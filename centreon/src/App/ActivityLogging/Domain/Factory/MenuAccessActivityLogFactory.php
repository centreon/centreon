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
use App\Security\Domain\Event\MenuAccessCreated;
use App\Security\Domain\Event\MenuAccessDeleted;
use App\Security\Domain\Event\MenuAccessDisabled;
use App\Security\Domain\Event\MenuAccessEnabled;
use App\Security\Domain\Event\MenuAccessEvent;
use App\Security\Domain\Event\MenuAccessUpdated;

/**
 * Menu access events carry their values, not the aggregate.
 */
final readonly class MenuAccessActivityLogFactory
{
    public function create(MenuAccessEvent $event): ActivityLog
    {
        $action = match (true) {
            $event instanceof MenuAccessCreated => ActionEnum::Add,
            $event instanceof MenuAccessUpdated => ActionEnum::Update,
            $event instanceof MenuAccessEnabled => ActionEnum::Enable,
            $event instanceof MenuAccessDisabled => ActionEnum::Disable,
            $event instanceof MenuAccessDeleted => ActionEnum::Delete,
            default => throw new \LogicException(sprintf('No activity log action for "%s".', $event::class)),
        };

        return new ActivityLog(
            id: null,
            action: $action,
            actor: new Actor(id: new ActorId($event->actor->userId->value)),
            target: new Target(
                id: new TargetId($event->id->value),
                name: new TargetName($event->name->value),
                type: TargetTypeEnum::MenuAccess,
            ),
            performedAt: $event->firedAt,
            details: in_array($action, [ActionEnum::Add, ActionEnum::Update], true) ? $this->details($event) : [],
        );
    }

    /**
     * By legacy key and in legacy format, but for the pages: legacy only logs the rights, not the pages they are on.
     *
     * @return array<string, string>
     */
    private function details(MenuAccessEvent $event): array
    {
        $rights = [];
        foreach ($event->pageRights->byPageId as $pageId => $right) {
            $rights[] = "{$pageId}:{$right->value}";
        }

        return [
            'acl_topo_name' => $event->name->value,
            'acl_topo_alias' => $event->alias,
            'acl_topo_activate' => $event->isActivated ? '1' : '0',
            'acl_comments' => $event->comment,
            'acl_groups' => implode(',', $event->accessGroupIds),
            'acl_r_topos' => implode(',', $rights),
        ];
    }
}
