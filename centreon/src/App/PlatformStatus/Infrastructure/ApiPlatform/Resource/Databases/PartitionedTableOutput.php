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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\Resource\Databases;

use ApiPlatform\Metadata\ApiProperty;
use App\PlatformStatus\Domain\Model\Databases\PartitioningStateEnum;

final readonly class PartitionedTableOutput
{
    /**
     * @param list<TablePartitionOutput> $partitions
     */
    public function __construct(
        public string $name,
        #[ApiProperty(description: '`late`: fewer days are ready than the setting asks for. `stopped`: no partition is left for today')]
        public PartitioningStateEnum $state,
        #[ApiProperty(description: 'Whether it still holds days that are older than its retention')]
        public bool $isCleaningLate,
        #[ApiProperty(description: 'null when its data is never dropped')]
        public ?int $retentionInDays,
        #[ApiProperty(description: 'When the last day that has a partition ends')]
        public ?\DateTimeImmutable $preparedUntil,
        #[ApiProperty(description: 'From the oldest to the newest')]
        public array $partitions,
    ) {
    }
}
