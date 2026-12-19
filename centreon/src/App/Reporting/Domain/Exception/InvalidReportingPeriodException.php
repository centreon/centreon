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

namespace App\Reporting\Domain\Exception;

/**
 * A reporting period that cannot be reported on, with the reason a client can act upon.
 */
final class InvalidReportingPeriodException extends \InvalidArgumentException
{
    public static function endsBeforeItStarts(): self
    {
        return new self('The first day of the period must not be after its last day.');
    }

    public static function endsAfterYesterday(): self
    {
        return new self('The last day of the period must be yesterday at the latest: a day is reported once it is over.');
    }

    public static function tooLong(int $maxDays): self
    {
        return new self(sprintf('The period must not be longer than %d days.', $maxDays));
    }
}
