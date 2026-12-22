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

namespace Tests\App\Reporting\Infrastructure\Dbal;

use App\Reporting\Infrastructure\Dbal\ReportingTimeSettingsTransformer;
use PHPUnit\Framework\TestCase;

final class ReportingTimeSettingsTransformerTest extends TestCase
{
    public function testADayIsReportedWhenItsParameterIsOne(): void
    {
        $settings = (new ReportingTimeSettingsTransformer())->transform([
            'report_Monday' => '1',
            'report_Tuesday' => '0',
            'report_Wednesday' => '',
            'report_Thursday' => '2',
            'report_Friday' => '0',
            'report_Saturday' => '1',
            'report_Sunday' => '0',
            'report_hour_start' => '7',
            'report_minute_start' => '45',
            'report_hour_end' => '24',
            'report_minute_end' => '0',
        ]);

        self::assertSame([1, 6], $settings->weekdays());
        self::assertSame(27_900, $settings->dayStart);
        self::assertSame(86_400, $settings->dayEnd);
    }

    public function testAMissingParameterTakesTheDefaultOfTheCron(): void
    {
        $settings = (new ReportingTimeSettingsTransformer())->transform([]);

        self::assertSame([1, 2, 3, 4, 5, 6, 7], $settings->weekdays());
        self::assertSame(0, $settings->dayStart);
        self::assertSame(86_400, $settings->dayEnd);
    }

    public function testHoursAreKeptWithinTheDay(): void
    {
        $settings = (new ReportingTimeSettingsTransformer())->transform(['report_hour_start' => '-1', 'report_hour_end' => '25']);

        self::assertSame(0, $settings->dayStart);
        self::assertSame(86_400, $settings->dayEnd);
    }
}
