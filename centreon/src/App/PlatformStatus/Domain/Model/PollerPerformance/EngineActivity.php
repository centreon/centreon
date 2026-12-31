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

namespace App\PlatformStatus\Domain\Model\PollerPerformance;

/**
 * What the engine of a poller does now.
 */
final readonly class EngineActivity
{
    /**
     * @param float|null $hostCheckLatency in seconds, as the others: null when it is not measured
     */
    public function __construct(
        public EngineStateEnum $state = EngineStateEnum::Unknown,
        public ?string $version = null,
        public ?\DateTimeImmutable $startedAt = null,
        public ?\DateTimeImmutable $lastAliveAt = null,
        public ?float $hostCheckLatency = null,
        public ?float $serviceCheckLatency = null,
        public ?float $hostCheckExecutionTime = null,
        public ?float $serviceCheckExecutionTime = null,
    ) {
    }
}
