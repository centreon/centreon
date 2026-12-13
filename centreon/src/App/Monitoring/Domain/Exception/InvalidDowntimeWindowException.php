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
 * The window of a downtime is over already: the request was valid when sent, but the clock of the handler, the
 * last word on "now", has passed its end. The criteria name the end time, as the request names it, so that the
 * answer points at that field.
 */
final class InvalidDowntimeWindowException extends AggregateConflictException
{
    private function __construct(string $message)
    {
        parent::__construct(['endTime' => true], $message);
    }

    public static function endNotInFuture(): self
    {
        return new self('The end time must be in the future.');
    }
}
