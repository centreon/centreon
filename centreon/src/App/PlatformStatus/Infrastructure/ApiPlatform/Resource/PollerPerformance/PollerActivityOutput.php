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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\Resource\PollerPerformance;

use ApiPlatform\Metadata\ApiProperty;
use App\PlatformStatus\Domain\Model\PollerPerformance\EngineStateEnum;

final readonly class PollerActivityOutput
{
    public function __construct(
        public int $id,
        public string $name,
        #[ApiProperty(description: 'Whether it runs on this server')]
        public bool $isLocal,
        #[ApiProperty(description: 'State of its engine. `stopped`: or without a sign of life. `unknown`: it never connected')]
        public EngineStateEnum $state,
        public ?string $version,
        public ?\DateTimeImmutable $startedAt,
        public ?\DateTimeImmutable $lastAliveAt,
        #[ApiProperty(description: 'Average, in seconds: null when it is not measured')]
        public ?float $hostCheckLatency,
        #[ApiProperty(description: 'Average, in seconds: null when it is not measured')]
        public ?float $serviceCheckLatency,
        #[ApiProperty(description: 'Average, in seconds: null when it is not measured')]
        public ?float $hostCheckExecutionTime,
        #[ApiProperty(description: 'Average, in seconds: null when it is not measured')]
        public ?float $serviceCheckExecutionTime,
    ) {
    }
}
