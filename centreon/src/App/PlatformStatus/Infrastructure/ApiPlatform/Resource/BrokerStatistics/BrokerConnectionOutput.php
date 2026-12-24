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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\Resource\BrokerStatistics;

use ApiPlatform\Metadata\ApiProperty;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnectionStateEnum;

readonly class BrokerConnectionOutput
{
    /**
     * @param list<string> $readFilters
     * @param list<string> $writeFilters
     */
    public function __construct(
        public string $name,
        public BrokerConnectionStateEnum $state,
        #[ApiProperty(description: 'What it was doing, in the words of the broker')]
        public string $status,
        public float $eventsPerSecond,
        public int $queuedEvents,
        #[ApiProperty(description: 'Events sent or received, whose reception is not confirmed yet')]
        public int $unacknowledgedEvents,
        public ?\DateTimeImmutable $lastEventAt,
        public ?\DateTimeImmutable $lastConnectionAttemptAt,
        public ?\DateTimeImmutable $lastConnectionSuccessAt,
        #[ApiProperty(description: 'Whether events that cannot be sent wait in a file')]
        public bool $hasQueueFile,
        #[ApiProperty(description: 'Where they wait, null when none does or when the broker does not tell')]
        public ?string $queueFile,
        public ?string $memoryFile,
        #[ApiProperty(description: 'The types of events it receives, or `all`')]
        public array $readFilters,
        #[ApiProperty(description: 'The types of events it sends, or `all`')]
        public array $writeFilters,
    ) {
    }
}
