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

namespace App\ActivityLogging\Domain\Repository;

use App\ActivityLogging\Domain\Aggregate\ServiceParent;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\Shared\Domain\Collection;

/**
 * What the activity logs remember of the parents of a service, including the parents deleted since.
 */
interface ServiceParentRepository
{
    /**
     * The parents recorded by the latest log of each service that records any. A service without
     * such a log is absent from the result.
     *
     * @param Collection<TargetId> $serviceIds
     *
     * @return Collection<ServiceParent> indexed by service id
     */
    public function findLatestParents(Collection $serviceIds): Collection;

    /**
     * The name each host was last logged with, else the one the monitoring knows. An id absent from
     * the result has no known name.
     *
     * @param Collection<HostId> $ids
     *
     * @return Collection<TargetName> indexed by host id
     */
    public function findStoredHostNames(Collection $ids): Collection;

    /**
     * The name each host group was last logged with. An id absent from the result has no known name.
     *
     * @param Collection<HostGroupId> $ids
     *
     * @return Collection<TargetName> indexed by host group id
     */
    public function findStoredHostGroupNames(Collection $ids): Collection;
}
