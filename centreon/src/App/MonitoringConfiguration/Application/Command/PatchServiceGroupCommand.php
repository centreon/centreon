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
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\NoValue;

/**
 * NoValue keeps the current value, null clears a clearable one. The relations are replaced, added to or removed from.
 */
final readonly class PatchServiceGroupCommand
{
    /**
     * @param ActingUser $actor whose scope bounds the group and the services
     * @param NoValue|ListChange<ServiceId> $serviceIds each given on the lowest host the actor sees it on
     * @param NoValue|ListChange<ServiceTemplatePair> $serviceTemplates
     * @param NoValue|ListChange<AccessGroupId> $resourceAccessRuleIds read on a Cloud platform only
     * @param bool $managesEveryRule whether the actor sees every resource access rule, not only those they are a
     *                               member of: a replacement keeps the rules they do not see
     */
    public function __construct(
        public ServiceGroupId $id,
        public ActingUser $actor,
        public NoValue|ServiceGroupName $name = new NoValue(),
        public NoValue|ServiceGroupAlias $alias = new NoValue(),
        public NoValue|GeoCoordinates|null $geoCoordinates = new NoValue(),
        public NoValue|ServiceGroupComment|null $comment = new NoValue(),
        public NoValue|bool $activated = new NoValue(),
        public NoValue|ListChange $serviceIds = new NoValue(),
        public NoValue|ListChange $serviceTemplates = new NoValue(),
        public NoValue|ListChange $resourceAccessRuleIds = new NoValue(),
        public bool $managesEveryRule = false,
    ) {
    }
}
