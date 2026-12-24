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

namespace App\Reporting\Domain\Model\Period;

use Webmozart\Assert\Assert;

/**
 * How long a reporting period lasts, in seconds, counting only the reporting hours of each day.
 */
final readonly class ReportingDuration
{
    /**
     * @param int $reported the hours of the reporting days only
     * @param int $total the hours of every day, reporting day or not
     */
    public function __construct(
        public int $reported,
        public int $total,
    ) {
        Assert::greaterThanEq($reported, 0);
        Assert::greaterThanEq($total, $reported);
    }
}
