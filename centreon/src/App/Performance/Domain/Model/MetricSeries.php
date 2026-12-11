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
 * The values of one metric over a time window, with its statistics and thresholds.
 *
 * The statistics (minimum, maximum, average, last) are those of the full resolution of the window, whatever the
 * sampling of the values. The thresholds are those stored with the metric, null when it has none.
 */
final readonly class MetricSeries
{
    /**
     * @param list<float|null> $values one per time step of the chart, null where no value was stored
     */
    public function __construct(
        public GraphMetric $metric,
        public CurveStyle $style,
        public array $values,
        public ?float $minimum,
        public ?float $maximum,
        public ?float $average,
        public ?float $last,
        public ?float $warningHigh,
        public ?float $warningLow,
        public ?float $criticalHigh,
        public ?float $criticalLow,
    ) {
        Assert::isList($values);
    }
}
