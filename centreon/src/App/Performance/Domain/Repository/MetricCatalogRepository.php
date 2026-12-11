<?php

/*
 * Copyright 2005 - 2026 Centreon (https://www.centreon.com/)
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

namespace App\Performance\Domain\Repository;

use App\Performance\Domain\Model\GraphHost;
use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Model\GraphService;
use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;

/**
 * The hosts, services and metrics that have graph data, restricted to what the criteria's acting user may see:
 * a host and service pair outside their resource ACL is absent from every result, exactly as if it did not exist.
 */
interface MetricCatalogRepository
{
    /**
     * Hosts ordered by name.
     *
     * @return \IteratorAggregate<int, GraphHost>&\Countable
     */
    public function findHosts(MetricCatalogCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * Services ordered by host name, then service name.
     *
     * @return \IteratorAggregate<int, GraphService>&\Countable
     */
    public function findServices(MetricCatalogCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * Metrics ordered by host name, service name, then metric name.
     *
     * @return \IteratorAggregate<int, GraphMetric>&\Countable
     */
    public function findMetrics(MetricCatalogCriteria $criteria): \IteratorAggregate&\Countable;
}
