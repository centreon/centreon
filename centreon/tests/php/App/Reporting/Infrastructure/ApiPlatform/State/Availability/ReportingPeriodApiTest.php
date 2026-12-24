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

namespace Tests\App\Reporting\Infrastructure\ApiPlatform\State\Availability;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Reporting\Infrastructure\ApiPlatform\AvailabilityApiTestTrait;
use Tests\App\Shared\ApiTestCase;

/**
 * The reporting period every availability report reads, on 2026-12-16 at 10:30 UTC.
 */
final class ReportingPeriodApiTest extends ApiTestCase
{
    use AvailabilityApiTestTrait;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidPeriods(): iterable
    {
        yield 'an unknown preset' => ['?period=last_week', 'The "period" must be one of: yesterday, this_week, last_7_days, this_month, last_30_days, last_month, this_year, last_year.'];

        yield 'a preset and days' => ['?period=yesterday&start=2026-11-02&end=2026-11-08', 'Ask for a "period" or for "start" and "end" days, not both.'];

        yield 'a first day only' => ['?start=2026-11-02', 'Ask for both "start" and "end" days.'];

        yield 'a last day only' => ['?end=2026-11-02', 'Ask for both "start" and "end" days.'];

        yield 'a time' => ['?start=2026-11-02T00:00:00&end=2026-11-08', 'The "start" day must be a date, YYYY-MM-DD.'];

        yield 'a day that does not exist' => ['?start=2026-11-02&end=2026-02-30', 'The "end" day must be a date, YYYY-MM-DD.'];

        yield 'an array' => ['?start[]=2026-11-02&end=2026-11-08', 'The "start" day must be a date, YYYY-MM-DD.'];

        yield 'reversed days' => ['?start=2026-11-08&end=2026-11-02', 'The first day of the period must not be after its last day.'];

        yield 'today' => ['?start=2026-12-10&end=2026-12-16', 'The last day of the period must be yesterday at the latest: a day is reported once it is over.'];

        yield 'more than a year' => ['?start=2025-12-01&end=2026-12-02', 'The period must not be longer than 366 days.'];
    }

    #[DataProvider('provideInvalidPeriods')]
    public function testItRefusesAnInvalidPeriod(string $query, string $message): void
    {
        $this->login('admin');

        foreach (["hosts/{$this->ids['web01']}", "host_groups/{$this->ids['hgWeb']}/hosts", "service_groups/{$this->ids['sgMain']}/days"] as $path) {
            $this->request('GET', "/api/reporting/availability/{$path}{$query}");

            self::assertResponseStatusCodeSame(400, $path);
            self::assertJsonContains(['message' => $message]);
        }
    }

    public function testItReportsOnYesterdayByDefault(): void
    {
        $this->login('admin');

        $period = $this->request('GET', "/api/reporting/availability/hosts/{$this->ids['web01']}")->toArray()['period'];

        self::assertSame(
            ['start' => '2026-12-15T00:00:00+00:00', 'end' => '2026-12-16T00:00:00+00:00', 'timezone' => 'UTC', 'preset' => 'yesterday', 'reported_duration' => 86_400],
            self::objectAt($period),
        );
    }

    public function testItResolvesAPresetOnTheDaysOfThePlatform(): void
    {
        $this->login('admin');

        $period = $this->request('GET', "/api/reporting/availability/hosts/{$this->ids['web01']}?period=last_month")->toArray()['period'];

        self::assertSame('2026-11-01T00:00:00+00:00', self::at($period, 'start'));
        self::assertSame('2026-12-01T00:00:00+00:00', self::at($period, 'end'));
        self::assertSame('last_month', self::at($period, 'preset'));
        self::assertSame(30 * 86_400, self::at($period, 'reported_duration'));
    }

    public function testTheLongestPeriodIsALeapYear(): void
    {
        $this->login('admin');

        $this->request('GET', "/api/reporting/availability/hosts/{$this->ids['web01']}?start=2025-12-15&end=2026-12-15");

        self::assertResponseIsSuccessful();
    }
}
