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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\StatusHistory;

use ApiPlatform\Metadata\ApiProperty;

/**
 * The status history of one host and service pair, as the segments drawn under its chart.
 */
final readonly class ServiceStatusHistoryOutput
{
    /**
     * @param list<StatusSegmentOutput> $segments
     */
    public function __construct(
        public int $performanceServiceId,
        public string $hostName,
        public string $serviceName,
        // embedded as plain objects: without genId false, JSON-LD would give each one a generated @id
        #[ApiProperty(genId: false)]
        public array $segments,
    ) {
    }
}
