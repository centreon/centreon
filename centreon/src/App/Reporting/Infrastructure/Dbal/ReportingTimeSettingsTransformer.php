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
 * Reads the reporting parameters as the legacy pages did: a day of the week is reported when its parameter is set
 * and not "0", and a missing hour or minute is 0.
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

    public function transform(mixed $from): ReportingTimeSettings
    {
        $weekdays = [];
        foreach (self::WEEKDAYS as $weekday => $key) {
            if (($from[$key] ?? '') !== '' && ($from[$key] ?? '') !== '0') {
                $weekdays[] = $weekday;
            }
        }

        return new ReportingTimeSettings(
            $weekdays,
            $this->secondsAfterMidnight($from['report_hour_start'] ?? '', $from['report_minute_start'] ?? ''),
            $this->secondsAfterMidnight($from['report_hour_end'] ?? '', $from['report_minute_end'] ?? ''),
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
