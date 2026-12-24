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
use App\Reporting\Domain\Model\Availability\ArchiveTotals;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Resource\ReportedHost;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

interface HostAvailabilityRepository
{
    /**
     * The host, unless it is unknown, a template, or out of the actor's access: these three answer alike.
     */
    public function findHost(HostId $hostId, ActingUser $actor): ?ReportedHost;

    /**
     * What the archive holds for the host over the window, added up.
     */
    public function getArchiveTotals(HostId $hostId, ArchiveWindow $window): ArchiveTotals;

    /**
     * What the archive holds for the host, day by day, oldest first.
     *
     * @return Collection<DailyArchive>
     */
    public function findDailyArchives(HostId $hostId, ArchiveWindow $window): Collection;
}
