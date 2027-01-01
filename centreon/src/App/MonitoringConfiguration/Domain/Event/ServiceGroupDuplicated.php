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

namespace App\MonitoringConfiguration\Domain\Event;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventInterface;

/**
 * The copy of a service group as stored, with its relations.
 */
final readonly class ServiceGroupDuplicated implements EventInterface
{
    /**
     * @param ServiceGroupId $id the copy
     * @param Collection<HostServicePair> $services
     * @param Collection<ServiceTemplatePair> $serviceTemplates
     * @param Collection<AccessGroupId> $resourceAccessRuleIds the rules giving access to the source, empty on-premise
     * @param Collection<PollerId> $pollerIds the pollers whose configuration now includes the copy
     */
    public function __construct(
        public ServiceGroupId $id,
        public ServiceGroupName $name,
        public ServiceGroupId $sourceId,
        public ?ServiceGroupAlias $alias,
        public ?GeoCoordinates $geoCoordinates,
        public ?ServiceGroupComment $comment,
        public bool $activated,
        public Collection $services,
        public Collection $serviceTemplates,
        public Collection $resourceAccessRuleIds,
        public Collection $pollerIds,
        public ActingUser $actor,
        public \DateTimeImmutable $firedAt,
    ) {
    }

    /**
     * @param Collection<AccessGroupId> $resourceAccessRuleIds
     * @param Collection<PollerId> $pollerIds
     */
    public static function of(
        ServiceGroup $copy,
        ServiceGroupId $sourceId,
        Collection $resourceAccessRuleIds,
        Collection $pollerIds,
        ActingUser $actor,
        \DateTimeImmutable $firedAt,
    ): self {
        return new self(
            id: $copy->id(),
            name: $copy->name,
            sourceId: $sourceId,
            alias: $copy->alias,
            geoCoordinates: $copy->geoCoordinates,
            comment: $copy->comment,
            activated: $copy->isActivated,
            services: $copy->services,
            serviceTemplates: $copy->serviceTemplates,
            resourceAccessRuleIds: $resourceAccessRuleIds,
            pollerIds: $pollerIds,
            actor: $actor,
            firedAt: $firedAt,
        );
    }

    public function firedAt(): \DateTimeImmutable
    {
        return $this->firedAt;
    }
}
