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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

final readonly class CreateServiceGroupCommand
{
    /**
     * @param ActingUser $actor whose scope bounds the services
     * @param Collection<ServiceId> $serviceIds each stored on the lowest host the actor sees it on
     * @param Collection<ServiceTemplatePair> $serviceTemplates
     * @param Collection<AccessGroupId> $resourceAccessRuleIds read on a Cloud platform only
     * @param bool $mayGiveEveryResourceAccessRule whether the actor may give any rule, not only the ones they are a member of
     */
    public function __construct(
        public ServiceGroupName $name,
        public ServiceGroupAlias $alias,
        public ActingUser $actor,
        public ?GeoCoordinates $geoCoordinates = null,
        public ?ServiceGroupComment $comment = null,
        public bool $activated = true,
        public Collection $serviceIds = new Collection([], ServiceId::class),
        public Collection $serviceTemplates = new Collection([], ServiceTemplatePair::class),
        public Collection $resourceAccessRuleIds = new Collection([], AccessGroupId::class),
        public bool $mayGiveEveryResourceAccessRule = false,
    ) {
    }
}
