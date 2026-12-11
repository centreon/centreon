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

namespace App\Performance\Infrastructure\ApiPlatform\State;

use ApiPlatform\Validator\Exception\ValidationException;
use App\Performance\Domain\Model\TimeWindow;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Turns the "start" and "end" of a validated query into a time window, reporting a bad one as a violation of the
 * field at fault.
 */
final class QueryTimeWindow
{
    /** ISO 8601 with seconds, optional fraction and a mandatory offset: what Date.prototype.toISOString() sends. */
    public const DATE_TIME_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/';

    /**
     * A window the TimeWindow invariants reject is reported on "end": they are mostly about the end relative to the
     * start, an end before it or too far after it.
     */
    public static function fromQuery(string $start, string $end): TimeWindow
    {
        try {
            $startDate = new \DateTimeImmutable($start);
        } catch (\Exception) {
            throw self::invalid('start', 'The start is not a valid date and time.');
        }
        try {
            $endDate = new \DateTimeImmutable($end);
        } catch (\Exception) {
            throw self::invalid('end', 'The end is not a valid date and time.');
        }

        try {
            return new TimeWindow($startDate, $endDate);
        } catch (\InvalidArgumentException $exception) {
            throw self::invalid('end', $exception->getMessage());
        }
    }

    /**
     * A 422 on one field, in the same shape as the validator's violations: used for the checks the constraints cannot
     * express.
     */
    public static function invalid(string $propertyPath, string $message): ValidationException
    {
        return new ValidationException(new ConstraintViolationList([
            new ConstraintViolation($message, null, [], null, $propertyPath, null),
        ]));
    }
}
