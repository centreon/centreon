<?php

/*
 * Copyright 2005 - 2026 Centreon (https://www.centreon.com/)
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

namespace App\Performance\Domain\Model;

use Webmozart\Assert\Assert;

/**
 * The period a chart covers. Bounded so that one request cannot ask rrdtool for an arbitrarily long export.
 */
final readonly class TimeWindow
{
    /** A little over a year: the longest preset is one year, and a custom range may run slightly longer. */
    public const MAX_DAYS = 400;

    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
    ) {
        Assert::greaterThanEq($start->getTimestamp(), 0, 'The start of a time window cannot be before 1970.');
        Assert::greaterThan(
            $end->getTimestamp(),
            $start->getTimestamp(),
            'The end of a time window must be after its start.'
        );
        Assert::lessThanEq(
            $end->getTimestamp() - $start->getTimestamp(),
            self::MAX_DAYS * 86400,
            sprintf('A time window cannot be longer than %d days.', self::MAX_DAYS)
        );
    }
}
