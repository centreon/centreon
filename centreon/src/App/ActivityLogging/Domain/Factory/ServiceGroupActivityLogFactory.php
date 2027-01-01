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
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupCreated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDeleted;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDisabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDuplicated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupEnabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupUpdated;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;

/**
 * Service group events carry their values, not the aggregate: each has its own method.
 */
final readonly class ServiceGroupActivityLogFactory
{
    public function createForCreation(ServiceGroupCreated $event): ActivityLog
    {
        return new ActivityLog(
            id: null,
            action: ActionEnum::Add,
            actor: new Actor(id: new ActorId($event->actor->userId->value)),
            target: new Target(
                id: new TargetId($event->id->value),
                name: new TargetName($event->name->value),
                type: TargetTypeEnum::ServiceGroup,
            ),
            performedAt: $event->firedAt,
            details: $this->details($event),
        );
    }

    public function createForUpdate(ServiceGroupUpdated $event): ActivityLog
    {
        return $this->log(ActionEnum::Update, $event->id, $event->name, $event->actor, $event->firedAt, $this->details($event));
    }

    public function createForEnabling(ServiceGroupEnabled $event): ActivityLog
    {
        return $this->log(ActionEnum::Enable, $event->id, $event->name, $event->actor, $event->firedAt, []);
    }

    public function createForDisabling(ServiceGroupDisabled $event): ActivityLog
    {
        return $this->log(ActionEnum::Disable, $event->id, $event->name, $event->actor, $event->firedAt, []);
    }

    public function createForDeletion(ServiceGroupDeleted $event): ActivityLog
    {
        return $this->log(ActionEnum::Delete, $event->id, $event->name, $event->actor, $event->firedAt, []);
    }

    public function createForDuplication(ServiceGroupDuplicated $event): ActivityLog
    {
        return $this->log(ActionEnum::Add, $event->id, $event->name, $event->actor, $event->firedAt, $this->details($event));
    }

    /**
     * @param array<string, string> $details
     */
    private function log(ActionEnum $action, ServiceGroupId $id, ServiceGroupName $name, ActingUser $actor, \DateTimeImmutable $performedAt, array $details): ActivityLog
    {
        return new ActivityLog(
            id: null,
            action: $action,
            actor: new Actor(id: new ActorId($actor->userId->value)),
            target: new Target(
                id: new TargetId($id->value),
                name: new TargetName($name->value),
                type: TargetTypeEnum::ServiceGroup,
            ),
            performedAt: $performedAt,
            details: $details,
        );
    }

    /**
     * The form fields, by legacy key and in legacy format: a relation is its `<host id>-<service id>` pairs, comma
     * separated. The rules appear on a Cloud platform only.
     *
     * @return array<string, string>
     */
    private function details(ServiceGroupCreated|ServiceGroupUpdated|ServiceGroupDuplicated $event): array
    {
        $details = [
            'sg_name' => $event->name->value,
            'sg_alias' => (string) $event->alias?->value,
            'sg_comment' => (string) $event->comment?->value,
            'geo_coords' => (string) $event->geoCoordinates,
            'sg_activate' => $event->activated ? '1' : '0',
            'sg_hServices' => implode(',', array_map(
                static fn (HostServicePair $pair): string => $pair->hostId->value . '-' . $pair->serviceId->value,
                $event->services->toArray(),
            )),
            'sg_tServices' => implode(',', array_map(
                static fn (ServiceTemplatePair $pair): string => $pair->hostTemplateId->value . '-' . $pair->serviceTemplateId->value,
                $event->serviceTemplates->toArray(),
            )),
        ];

        if (count($event->resourceAccessRuleIds) > 0) {
            $details['resource_access_rules'] = implode(',', array_map(
                static fn (AccessGroupId $id): int => $id->value,
                $event->resourceAccessRuleIds->toArray(),
            ));
        }

        return $details;
    }
}
