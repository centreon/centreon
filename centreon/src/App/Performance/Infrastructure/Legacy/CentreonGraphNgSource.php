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

namespace App\Performance\Infrastructure\Legacy;

/**
 * The only class calling the legacy CentreonGraphNg: it applies the curve templates and asks rrdtool for every metric
 * in one run, so that all series share the same time steps. A metric without an RRD file is left out by it.
 */
final readonly class CentreonGraphNgSource implements RrdGraphSource
{
    public function read(int $userId, array $metricIds, int $start, int $end): mixed
    {
        // CentreonGraphNg runs as the user but checks no ACL: the metric ids are scoped before they get here.
        $graph = new \CentreonGraphNg($userId);
        // The metrics may come from several services: no single graph template is applied.
        $graph->setMultipleServices(1);
        foreach ($metricIds as $metricId) {
            $graph->addMetric($metricId);
        }

        return $graph->getGraph($start, $end);
    }
}
