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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\Reporting\Domain\Model\Availability\ArchiveTotals;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Reporting\Domain\Model\Availability\ServiceArchive;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Model\Resource\ReportedService;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Paginator;

interface ServiceAvailabilityRepository
{
    /**
     * The service of the host, unless it is unknown, not a service of the host, or out of the actor's access: these
     * answer alike.
     */
    public function findService(HostId $hostId, ServiceId $serviceId, ActingUser $actor): ?ReportedService;

    /**
     * What the archive holds for the service of the host over the window, added up.
     */
    public function getArchiveTotals(HostId $hostId, ServiceId $serviceId, ArchiveWindow $window): ArchiveTotals;

    /**
     * What the archive holds for the service of the host, day by day, oldest first.
     *
     * @return Collection<DailyArchive>
     */
    public function findDailyArchives(HostId $hostId, ServiceId $serviceId, ArchiveWindow $window): Collection;

    /**
     * The enabled services of the host, linked to it or to one of its host groups, that the actor may access, with
     * what the archive holds for each. A page when the criteria asks for one.
     *
     * @return Collection<ServiceArchive>|Paginator<ServiceArchive>
     */
    public function findHostServices(HostId $hostId, AvailabilityMemberCriteria $criteria): Collection|Paginator;

    /**
     * What the archive holds over the window for the enabled services of the host, linked to it or to one of its host
     * groups, that the actor may access, brought back to their average. The duration is the one of the reporting
     * period the window comes from.
     */
    public function getHostServicesArchive(HostId $hostId, ActingUser $actor, ArchiveWindow $window, ReportingDuration $duration): MembersArchive;
}
