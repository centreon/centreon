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
use App\PlatformStatus\Domain\Model\Databases\DatabaseRoleEnum;

final readonly class DatabaseServerOutput
{
    /**
     * @param list<DatabaseRoleEnum> $roles
     */
    public function __construct(
        #[ApiProperty(description: 'The databases it holds')]
        public array $roles,
        public string $engine,
        public string $version,
        public \DateTimeImmutable $startedAt,
        public int $connectionCount,
        #[ApiProperty(description: 'The most there were at once since it started')]
        public int $highestConnectionCount,
        public int $maxConnectionCount,
        #[ApiProperty(description: 'The memory it keeps the data in')]
        public int $memorySize,
        #[ApiProperty(description: 'The share of the reads served from this memory, from 0 to 1: null before any read')]
        public ?float $memoryHitRate,
    ) {
    }
}
