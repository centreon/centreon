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

namespace App\PlatformStatus\Domain\Model\Databases;

use Webmozart\Assert\Assert;

final readonly class DatabaseServer
{
    /**
     * @param non-empty-list<DatabaseRoleEnum> $roles the databases it holds
     * @param int $memorySize the memory it keeps the data in, in bytes
     * @param float|null $memoryHitRate the share of the reads served from this memory, null before any read
     */
    public function __construct(
        public array $roles,
        public string $engine,
        public string $version,
        public \DateTimeImmutable $startedAt,
        public int $connectionCount,
        public int $highestConnectionCount,
        public int $maxConnectionCount,
        public int $memorySize,
        public ?float $memoryHitRate,
    ) {
        Assert::notEmpty($roles);
        Assert::nullOrRange($memoryHitRate, 0, 1);
    }
}
