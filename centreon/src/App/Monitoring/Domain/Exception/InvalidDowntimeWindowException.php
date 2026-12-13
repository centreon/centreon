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

namespace App\Monitoring\Domain\Exception;

use App\Shared\Domain\Exception\AggregateConflictException;

/**
 * The window of a downtime cannot be applied: it ends before it starts, is over already, ends too late, or its
 * duration does not fit. The criteria name the value at fault, as the request names it, so that the answer points
 * at that field. Raised with the clock of the handler, the last word on "now".
 */
final class InvalidDowntimeWindowException extends AggregateConflictException
{
    /**
     * @param 'startTime'|'endTime'|'duration' $field
     */
    private function __construct(string $field, string $message)
    {
        parent::__construct([$field => true], $message);
    }

    public static function endNotAfterStart(): self
    {
        return new self('endTime', 'The end time must be after the start time.');
    }

    public static function endNotInFuture(): self
    {
        return new self('endTime', 'The end time must be in the future.');
    }

    public static function endTooLate(): self
    {
        return new self('endTime', 'The end time must be before the year 2100.');
    }

    public static function durationMissing(): self
    {
        return new self('duration', 'A flexible downtime needs a duration.');
    }

    public static function durationNotPositive(): self
    {
        return new self('duration', 'The duration must be a positive number of seconds.');
    }

    public static function durationLongerThanWindow(): self
    {
        return new self('duration', 'A flexible downtime cannot last longer than its window.');
    }
}
