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

use App\Reporting\Domain\Model\Resource\ReportedHost;
use App\Reporting\Domain\Model\Resource\ReportedHostGroup;
use App\Reporting\Domain\Model\Resource\ReportedServiceGroup;
use App\Reporting\Domain\Repository\Criteria\ReportedResourceCriteria;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Paginator;

/**
 * The resources the acting user may report on, by name, for the report pickers.
 */
interface ReportedResourceRepository
{
    /**
     * @return Collection<ReportedHost>|Paginator<ReportedHost>
     */
    public function findHosts(ReportedResourceCriteria $criteria): Collection|Paginator;

    /**
     * @return Collection<ReportedHostGroup>|Paginator<ReportedHostGroup>
     */
    public function findHostGroups(ReportedResourceCriteria $criteria): Collection|Paginator;

    /**
     * @return Collection<ReportedServiceGroup>|Paginator<ReportedServiceGroup>
     */
    public function findServiceGroups(ReportedResourceCriteria $criteria): Collection|Paginator;
}
