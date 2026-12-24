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

/**
 * The predefined reporting periods of the legacy pages. Each ends at the start of today, as the reporting cron
 * archives a day once it is over; a period "to date" starts on the first day of the week, month or year of
 * yesterday, so that it is never empty.
 */
enum PeriodPresetEnum: string
{
    case Yesterday = 'yesterday';
    case ThisWeek = 'this_week';
    case Last7Days = 'last_7_days';
    case ThisMonth = 'this_month';
    case Last30Days = 'last_30_days';
    case LastMonth = 'last_month';
    case ThisYear = 'this_year';
    case LastYear = 'last_year';
}
