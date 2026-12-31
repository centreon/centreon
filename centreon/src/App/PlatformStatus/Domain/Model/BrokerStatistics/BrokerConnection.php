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

namespace App\PlatformStatus\Domain\Model\BrokerStatistics;

use Webmozart\Assert\Assert;

/**
 * One link of a broker with the outside: a database, files, or another broker.
 */
final readonly class BrokerConnection
{
    /**
     * @param list<string> $readFilters the types of events it receives, or "all"
     * @param list<string> $writeFilters the types of events it sends, or "all"
     */
    public function __construct(
        public string $name,
        public BrokerConnectionStateEnum $state,
        public string $status,
        public float $eventsPerSecond,
        public int $queuedEvents,
        public int $unacknowledgedEvents,
        public ?\DateTimeImmutable $lastEventAt,
        public ?\DateTimeImmutable $lastConnectionAttemptAt,
        public ?\DateTimeImmutable $lastConnectionSuccessAt,
        public bool $hasQueueFile,
        public ?string $queueFile,
        public ?string $memoryFile,
        public array $readFilters,
        public array $writeFilters,
    ) {
        Assert::stringNotEmpty($name);
        Assert::greaterThanEq($eventsPerSecond, 0);
        Assert::natural($queuedEvents);
        Assert::natural($unacknowledgedEvents);
    }
}
