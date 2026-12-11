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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\Data;

use ApiPlatform\Metadata\ApiProperty;

/**
 * One series, with the field names the @centreon/ui chart reads.
 */
final readonly class PerformanceDataMetricOutput
{
    /**
     * @param list<float|null> $data
     */
    public function __construct(
        public int $metricId,
        public string $metric,
        public string $legend,
        public string $unit,
        public int $hostId,
        public string $hostName,
        public int $serviceId,
        public string $serviceName,
        #[ApiProperty(genId: false)]
        public PerformanceDataSourceOutput $dsData,
        public array $data,
        public ?float $minimumValue,
        public ?float $maximumValue,
        public ?float $averageValue,
        public ?float $lastValue,
        public ?float $warningHighThreshold,
        public ?float $warningLowThreshold,
        public ?float $criticalHighThreshold,
        public ?float $criticalLowThreshold,
    ) {
    }
}
