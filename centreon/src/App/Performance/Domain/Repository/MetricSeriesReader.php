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

namespace App\Performance\Domain\Repository;

use App\Performance\Domain\Exception\MetricSeriesUnavailableException;
use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Model\MetricChart;
use App\Performance\Domain\Model\TimeWindow;
use App\Security\Domain\Aggregate\ActingUser;

/**
 * Reads the stored values of metrics. It trusts the metrics it is given: they must come from the
 * {@see MetricCatalogRepository}, which already restricted them to what the acting user may see.
 */
interface MetricSeriesReader
{
    /**
     * The values of the metrics over the window, on time steps they all share. A metric with nothing stored yet may
     * be missing from the chart: that is not a failure.
     *
     * @param non-empty-list<GraphMetric> $metrics
     *
     * @throws MetricSeriesUnavailableException when the stored values cannot be read
     */
    public function read(ActingUser $actor, array $metrics, TimeWindow $window): MetricChart;
}
