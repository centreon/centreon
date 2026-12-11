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
 * Where the series of metrics are drawn from: the legacy CentreonGraphNg, behind an interface so that what is done
 * with its output can be tested without rrdtool.
 */
interface RrdGraphSource
{
    /**
     * @param non-empty-list<int> $metricIds
     *
     * @throws \Throwable when the legacy code fails
     *
     * @return mixed the array CentreonGraphNg::getGraph() returns, or whatever it returns instead
     */
    public function read(int $userId, array $metricIds, int $start, int $end): mixed;
}
