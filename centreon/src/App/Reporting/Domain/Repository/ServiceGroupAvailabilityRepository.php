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

namespace App\Reporting\Domain\Repository;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Reporting\Domain\Model\Availability\ServiceArchive;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Model\Resource\ReportedServiceGroup;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Paginator;

interface ServiceGroupAvailabilityRepository
{
    /**
     * The enabled service group, unless it is unknown or out of the actor's access: both answer alike.
     */
    public function findServiceGroup(ServiceGroupId $serviceGroupId, ActingUser $actor): ?ReportedServiceGroup;

    /**
     * The enabled services of the group, on enabled hosts, that the actor may access, with what the archive holds
     * for each. A page when the criteria asks for one.
     *
     * @return Collection<ServiceArchive>|Paginator<ServiceArchive>
     */
    public function findMembers(ServiceGroupId $serviceGroupId, AvailabilityMemberCriteria $criteria): Collection|Paginator;

    /**
     * Day by day, oldest first, the average of what the archive holds that day for the services of the group that
     * the actor may access, their alerts added up.
     *
     * @return Collection<DailyArchive>
     */
    public function findDailyArchives(ServiceGroupId $serviceGroupId, ActingUser $actor, ArchiveWindow $window): Collection;

    /**
     * What the archive holds over the window for the enabled services of the group, on enabled hosts, that the actor
     * may access, brought back to their average. The duration is the one of the reporting period the window comes
     * from.
     */
    public function getMembersArchive(ServiceGroupId $serviceGroupId, ActingUser $actor, ArchiveWindow $window, ReportingDuration $duration): MembersArchive;
}
