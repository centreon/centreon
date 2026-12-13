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

namespace App\Monitoring\Domain\Model\Downtime;

use App\Monitoring\Domain\Exception\InvalidDowntimeWindowException;

/**
 * When a downtime a user schedules applies. A fixed downtime lasts from its start to its end. A flexible one
 * starts when the resource fails within that window, and lasts for its duration from then.
 *
 * Its rules depend on the clock and are checked once more here, after the request was validated: a breach is a
 * domain exception that names the value at fault, never a server error.
 */
final readonly class DowntimeWindow
{
    /**
     * The first moment a downtime may no longer end at, 2100-01-01T00:00:00Z: the year the engines and the other
     * APIs refuse too, see \Core\Domain\RealTime\Model\Downtime::DOWNTIME_YEAR_MAX.
     */
    public const END_LIMIT = 4102444800;

    /**
     * @param int $duration in seconds: for a fixed downtime the length of its window, for a flexible one how long it
     *                      runs once started
     *
     * @throws InvalidDowntimeWindowException
     */
    private function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
        public bool $fixed,
        public int $duration,
        \DateTimeImmutable $now,
    ) {
        $length = $end->getTimestamp() - $start->getTimestamp();
        if ($length <= 0) {
            throw InvalidDowntimeWindowException::endNotAfterStart();
        }

        if ($end->getTimestamp() <= $now->getTimestamp()) {
            throw InvalidDowntimeWindowException::endNotInFuture();
        }

        if ($end->getTimestamp() >= self::END_LIMIT) {
            throw InvalidDowntimeWindowException::endTooLate();
        }

        if ($duration < 1) {
            throw InvalidDowntimeWindowException::durationNotPositive();
        }

        if ($duration > $length) {
            throw InvalidDowntimeWindowException::durationLongerThanWindow();
        }
    }

    /**
     * @throws InvalidDowntimeWindowException
     */
    public static function fixed(\DateTimeImmutable $start, \DateTimeImmutable $end, \DateTimeImmutable $now): self
    {
        return new self($start, $end, true, max(1, $end->getTimestamp() - $start->getTimestamp()), $now);
    }

    /**
     * @param int|null $duration null when the request gave none, which a flexible downtime needs
     *
     * @throws InvalidDowntimeWindowException
     */
    public static function flexible(\DateTimeImmutable $start, \DateTimeImmutable $end, ?int $duration, \DateTimeImmutable $now): self
    {
        if ($duration === null) {
            throw InvalidDowntimeWindowException::durationMissing();
        }

        return new self($start, $end, false, $duration, $now);
    }
}
