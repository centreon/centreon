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
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Event\ResourceAccessCreated;
use App\Security\Domain\Event\ResourceAccessDeleted;
use App\Security\Domain\Event\ResourceAccessDisabled;
use App\Security\Domain\Event\ResourceAccessEnabled;
use App\Security\Domain\Event\ResourceAccessEvent;
use App\Security\Domain\Event\ResourceAccessUpdated;

/**
 * Resource access events carry their values, not the aggregate.
 */
final readonly class ResourceAccessActivityLogFactory
{
    private const INCLUDES_ALL_KEYS = [
        ResourceAccessTargetTypeEnum::Host->value => 'all_hosts',
        ResourceAccessTargetTypeEnum::HostGroup->value => 'all_hostgroups',
        ResourceAccessTargetTypeEnum::ServiceGroup->value => 'all_servicegroups',
        ResourceAccessTargetTypeEnum::ImageFolder->value => 'all_image_folders',
    ];
    private const TARGET_KEYS = [
        ResourceAccessTargetTypeEnum::Host->value => 'acl_hosts',
        ResourceAccessTargetTypeEnum::HostGroup->value => 'acl_hostgroup',
        ResourceAccessTargetTypeEnum::ExcludedHost->value => 'acl_hostexclude',
        ResourceAccessTargetTypeEnum::ServiceGroup->value => 'acl_sg',
        ResourceAccessTargetTypeEnum::MetaService->value => 'acl_meta',
        ResourceAccessTargetTypeEnum::ImageFolder->value => 'acl_image_folder',
        ResourceAccessTargetTypeEnum::Poller->value => 'acl_pollers',
        ResourceAccessTargetTypeEnum::HostCategory->value => 'acl_hc',
        ResourceAccessTargetTypeEnum::ServiceCategory->value => 'acl_sc',
    ];

    public function create(ResourceAccessEvent $event): ActivityLog
    {
        $action = match (true) {
            $event instanceof ResourceAccessCreated => ActionEnum::Add,
            $event instanceof ResourceAccessUpdated => ActionEnum::Update,
            $event instanceof ResourceAccessEnabled => ActionEnum::Enable,
            $event instanceof ResourceAccessDisabled => ActionEnum::Disable,
            $event instanceof ResourceAccessDeleted => ActionEnum::Delete,
            default => throw new \LogicException(sprintf('No activity log action for "%s".', $event::class)),
        };

        return new ActivityLog(
            id: null,
            action: $action,
            actor: new Actor(id: new ActorId($event->actor->userId->value)),
            target: new Target(
                id: new TargetId($event->id->value),
                name: new TargetName($event->name->value),
                type: TargetTypeEnum::ResourceAccess,
            ),
            performedAt: $event->firedAt,
            details: in_array($action, [ActionEnum::Add, ActionEnum::Update], true) ? $this->details($event) : [],
        );
    }

    /**
     * By legacy key and in legacy format.
     *
     * @return array<string, string>
     */
    private function details(ResourceAccessEvent $event): array
    {
        $details = [
            'acl_res_name' => $event->name->value,
            'acl_res_alias' => $event->description,
            'acl_res_comment' => $event->comment,
            'acl_res_activate' => $event->isActivated ? '1' : '0',
            'acl_groups' => implode(',', $event->accessGroupIds),
        ];

        foreach (ResourceAccessTargetTypeEnum::cases() as $type) {
            if ($type->canBeIncludedAsAWhole()) {
                $details[self::INCLUDES_ALL_KEYS[$type->value]] = $event->targets->includesAll($type) ? '1' : '0';
            }
            $details[self::TARGET_KEYS[$type->value]] = implode(',', $event->targets->of($type));
        }

        return $details;
    }
}
