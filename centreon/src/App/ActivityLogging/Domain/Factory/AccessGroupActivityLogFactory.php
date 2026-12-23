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
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Event\AccessGroupCreated;
use App\Security\Domain\Event\AccessGroupDeleted;
use App\Security\Domain\Event\AccessGroupDisabled;
use App\Security\Domain\Event\AccessGroupEnabled;
use App\Security\Domain\Event\AccessGroupEvent;
use App\Security\Domain\Event\AccessGroupUpdated;

/**
 * Access group events carry their values, not the aggregate.
 */
final readonly class AccessGroupActivityLogFactory
{
    /** The form fields of the legacy page. */
    private const LINK_KEYS = [
        AccessGroupLinkTypeEnum::Contact->value => 'cg_contacts',
        AccessGroupLinkTypeEnum::ContactGroup->value => 'cg_contactGroups',
        AccessGroupLinkTypeEnum::MenuAccess->value => 'menuAccess',
        AccessGroupLinkTypeEnum::ActionAccess->value => 'actionAccess',
        AccessGroupLinkTypeEnum::ResourceAccess->value => 'resourceAccess',
    ];

    public function create(AccessGroupEvent $event): ActivityLog
    {
        $action = match (true) {
            $event instanceof AccessGroupCreated => ActionEnum::Add,
            $event instanceof AccessGroupUpdated => ActionEnum::Update,
            $event instanceof AccessGroupEnabled => ActionEnum::Enable,
            $event instanceof AccessGroupDisabled => ActionEnum::Disable,
            $event instanceof AccessGroupDeleted => ActionEnum::Delete,
            default => throw new \LogicException(sprintf('No activity log action for "%s".', $event::class)),
        };

        return new ActivityLog(
            id: null,
            action: $action,
            actor: new Actor(id: new ActorId($event->actor->userId->value)),
            target: new Target(
                id: new TargetId($event->id->value),
                name: new TargetName($event->name->value),
                type: TargetTypeEnum::AccessGroup,
            ),
            performedAt: $event->firedAt,
            details: in_array($action, [ActionEnum::Add, ActionEnum::Update], true) ? $this->details($event) : [],
        );
    }

    /**
     * By legacy key and in legacy format: a list is its ids, comma separated.
     *
     * @return array<string, string>
     */
    private function details(AccessGroupEvent $event): array
    {
        $details = [
            'acl_group_name' => $event->name->value,
            'acl_group_alias' => $event->alias,
            'acl_group_activate' => $event->isActivated ? '1' : '0',
        ];
        foreach (AccessGroupLinkTypeEnum::cases() as $type) {
            $details[self::LINK_KEYS[$type->value]] = implode(',', $event->links->of($type));
        }

        return $details;
    }
}
