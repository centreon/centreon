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

namespace App\Reporting\Infrastructure\Dbal;

use App\Reporting\Domain\Model\Period\ReportingTimeSettings;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Reads the reporting parameters as the reporting cron does, so that a report counts the time the cron archives: a
 * day of the week is reported when its parameter is 1, and a missing parameter takes the default of the cron, every
 * day from midnight to midnight.
 *
 * @phpstan-type ReportingParametersTypeAlias = array<string, string>
 *
 * @implements TransformerInterface<ReportingParametersTypeAlias, ReportingTimeSettings>
 */
final readonly class ReportingTimeSettingsTransformer implements TransformerInterface
{
    public const WEEKDAYS = [
        1 => 'report_Monday',
        2 => 'report_Tuesday',
        3 => 'report_Wednesday',
        4 => 'report_Thursday',
        5 => 'report_Friday',
        6 => 'report_Saturday',
        7 => 'report_Sunday',
    ];
    public const KEYS = [
        ...self::WEEKDAYS,
        'report_hour_start',
        'report_minute_start',
        'report_hour_end',
        'report_minute_end',
    ];
    private const SECONDS_PER_DAY = 86_400;

    /** The defaults of the cron: centreon::script::dashboardBuilder. */
    private const DEFAULT_WEEKDAY = '1';
    private const DEFAULT_HOUR_START = '0';
    private const DEFAULT_HOUR_END = '24';
    private const DEFAULT_MINUTE = '0';

    public function transform(mixed $from): ReportingTimeSettings
    {
        $weekdays = [];
        foreach (self::WEEKDAYS as $weekday => $key) {
            if ((int) ($from[$key] ?? self::DEFAULT_WEEKDAY) === 1) {
                $weekdays[] = $weekday;
            }
        }

        return new ReportingTimeSettings(
            $weekdays,
            $this->secondsAfterMidnight($from['report_hour_start'] ?? self::DEFAULT_HOUR_START, $from['report_minute_start'] ?? self::DEFAULT_MINUTE),
            $this->secondsAfterMidnight($from['report_hour_end'] ?? self::DEFAULT_HOUR_END, $from['report_minute_end'] ?? self::DEFAULT_MINUTE),
        );
    }

    /**
     * Within the day, as the hours run from 0 to 24.
     */
    private function secondsAfterMidnight(string $hour, string $minute): int
    {
        $seconds = (int) $hour * 3600 + (int) $minute * 60;

        return max(0, min(self::SECONDS_PER_DAY, $seconds));
    }
}
