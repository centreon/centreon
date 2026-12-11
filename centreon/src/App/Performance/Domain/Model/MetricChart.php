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

namespace App\Performance\Domain\Model;

use Webmozart\Assert\Assert;

/**
 * Series that share the same time steps, ready to be drawn on one chart.
 */
final readonly class MetricChart
{
    /** The base of the unit prefixes, unless the graph template asks for 1024. */
    public const DEFAULT_BASE = 1000;

    /**
     * @param 1000|1024 $base the base of the unit prefixes (k, M, G…)
     * @param list<int> $times Unix timestamps of the time steps
     * @param list<MetricSeries> $series
     */
    public function __construct(
        public int $base,
        public array $times,
        public array $series,
    ) {
        Assert::oneOf($base, [1000, 1024]);
        Assert::isList($times);
        foreach ($times as $index => $time) {
            Assert::true($index === 0 || $time > $times[$index - 1], 'The time steps of a chart are in ascending order.');
        }
        Assert::isList($series);
        foreach ($series as $oneSeries) {
            Assert::count($oneSeries->values, count($times), 'Each series must have one value per time step.');
        }
    }
}
