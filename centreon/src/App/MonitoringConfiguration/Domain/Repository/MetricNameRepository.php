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

namespace App\MonitoringConfiguration\Domain\Repository;

use App\MonitoringConfiguration\Domain\Aggregate\MetricName\MetricName;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MetricNameCriteria;
use App\Shared\Domain\Collection;

interface MetricNameRepository
{
    /**
     * The distinct names of the metrics collected so far that a curve can style, whatever their host or service, in
     * alphabetical order; the search ignores the case. Not scoped by ACL, as legacy. Only the page the criteria's
     * pagination asks for, if any.
     *
     * @return Collection<MetricName>
     */
    public function findAll(MetricNameCriteria $criteria): Collection;

    /**
     * The number of names {@see findAll()} lists for the criteria, whatever its pagination.
     */
    public function countAll(MetricNameCriteria $criteria): int;
}
