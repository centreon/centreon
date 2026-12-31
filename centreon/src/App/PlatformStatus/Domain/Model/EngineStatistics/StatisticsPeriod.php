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

namespace App\PlatformStatus\Domain\Model\EngineStatistics;

use Webmozart\Assert\Assert;

final readonly class StatisticsPeriod
{
    /** Nothing was measured before, nor longer than that: reading it would only cost memory. */
    private const EARLIEST_START = '2000-01-01T00:00:00Z';
    private const MAXIMUM_DURATION = '5 years';

    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
    ) {
        Assert::lessThan($start, $end, 'The period must end after it starts.');
        Assert::greaterThanEq($start, new \DateTimeImmutable(self::EARLIEST_START), 'The period must start after the year 2000.');
        Assert::lessThanEq($end, $start->modify('+' . self::MAXIMUM_DURATION), 'The period must not last more than ' . self::MAXIMUM_DURATION . '.');
    }
}
