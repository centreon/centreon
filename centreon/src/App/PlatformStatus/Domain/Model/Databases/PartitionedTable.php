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

use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

/**
 * A table split by day, so that the days that are too old are dropped at once. A daily task prepares the partitions of
 * the next days, and another one drops the old ones.
 */
final readonly class PartitionedTable
{
    private const SECONDS_IN_A_DAY = 86400;

    /** The tasks run during the night: a partition may be a day younger, or older, before they do. */
    private const TOLERATED_DAYS = 2;

    /**
     * @param int|null $retentionInDays null when its data is never dropped
     * @param int $preparedDays how many days ahead the daily task prepares
     * @param Collection<TablePartition> $partitions from the oldest to the newest, none when it is not partitioned
     */
    public function __construct(
        public string $name,
        public ?int $retentionInDays,
        public int $preparedDays,
        public Collection $partitions,
    ) {
        Assert::stringNotEmpty($name);
        Assert::nullOrPositiveInteger($retentionInDays);
        Assert::natural($preparedDays);
    }

    public function state(\DateTimeImmutable $now): PartitioningStateEnum
    {
        $preparedUntil = $this->preparedUntil();
        if (! $preparedUntil instanceof \DateTimeImmutable) {
            return $this->partitions->count() === 0 ? PartitioningStateEnum::NotPartitioned : PartitioningStateEnum::Stopped;
        }

        $secondsAhead = $preparedUntil->getTimestamp() - $now->getTimestamp();

        return match (true) {
            $secondsAhead <= 0 => PartitioningStateEnum::Stopped,
            $secondsAhead < ($this->preparedDays - self::TOLERATED_DAYS) * self::SECONDS_IN_A_DAY => PartitioningStateEnum::Late,
            default => PartitioningStateEnum::UpToDate,
        };
    }

    /**
     * Whether it still holds days that are older than its retention.
     */
    public function isCleaningLate(\DateTimeImmutable $now): bool
    {
        if ($this->retentionInDays === null) {
            return false;
        }

        $oldestExpected = $now->getTimestamp() - ($this->retentionInDays + self::TOLERATED_DAYS) * self::SECONDS_IN_A_DAY;
        foreach ($this->partitions as $partition) {
            if ($partition->endsAt instanceof \DateTimeImmutable) {
                return $partition->endsAt->getTimestamp() < $oldestExpected;
            }
        }

        return false;
    }

    /**
     * When the last day that has a partition ends, null when there is none.
     */
    public function preparedUntil(): ?\DateTimeImmutable
    {
        $preparedUntil = null;
        foreach ($this->partitions as $partition) {
            $preparedUntil = $partition->endsAt ?? $preparedUntil;
        }

        return $preparedUntil;
    }
}
