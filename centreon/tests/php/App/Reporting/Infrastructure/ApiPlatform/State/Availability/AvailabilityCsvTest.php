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

use App\Reporting\Domain\Model\Availability\ArchiveTotals;
use App\Reporting\Domain\Model\Availability\Availability;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Period\PeriodPresetEnum;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Model\Period\ReportingPeriod;
use App\Reporting\Domain\Model\Period\TimeRange;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\AvailabilityCsv;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\ReportingRequest;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;

final class AvailabilityCsvTest extends TestCase
{
    public function testItWritesTheSectionsOfAReport(): void
    {
        $request = $this->request();
        $availability = Availability::overPeriod(
            ArchiveTotals::of(ResourceTypeEnum::Host, ['up' => 43_200, 'down' => 21_600], ['down' => 2]),
            $request->duration,
        );
        $day = new DailyArchive(
            $request->period->start->getTimestamp(),
            $request->period->end->getTimestamp(),
            ArchiveTotals::of(ResourceTypeEnum::Host, ['up' => 43_200, 'down' => 21_600], ['down' => 2]),
        );

        $csv = (new AvailabilityCsv(['Host group'], ['web; "front"'], $request))
            ->addAvailability($availability)
            ->addMembers(ResourceTypeEnum::Host, ['Host'], [['names' => ['@evil'], 'availability' => $availability]])
            ->addDays(ResourceTypeEnum::Host, new Collection([$day], DailyArchive::class), $request->period->timezone())
            ->toString();

        self::assertSame(
            <<<'CSV'
                "Host group";Start;End;"Reported duration (s)"
                "web; ""front""";2026-12-15T00:00:00+01:00;2026-12-16T00:00:00+01:00;86400

                Status;"Duration (s)";Percentage;"Percentage of known time";Alerts
                up;43200;50;66.67;0
                down;21600;25;33.33;2
                unreachable;0;0;0;0
                downtime;0;0;;
                undetermined;21600;25;;
                Total;86400;;;2

                Host;"Up (s)";"Up %";"Up % of known time";"Up alerts";"Down (s)";"Down %";"Down % of known time";"Down alerts";"Unreachable (s)";"Unreachable %";"Unreachable % of known time";"Unreachable alerts";"Downtime (s)";"Downtime %";"Undetermined (s)";"Undetermined %";"Total alerts"
                '@evil;43200;50;66.67;0;21600;25;33.33;2;0;0;0;0;0;0;21600;25;2

                Day;"Duration (s)";"Up (s)";"Up %";"Up % of known time";"Up alerts";"Down (s)";"Down %";"Down % of known time";"Down alerts";"Unreachable (s)";"Unreachable %";"Unreachable % of known time";"Unreachable alerts";"Downtime (s)";"Downtime %";"Undetermined (s)";"Undetermined %";"Total alerts"
                2026-12-15;64800;43200;66.67;66.67;0;21600;33.33;33.33;2;0;0;0;0;0;0;0;0;2

                CSV,
            $csv,
        );
    }

    private function request(): ReportingRequest
    {
        $period = ReportingPeriod::fromPreset(PeriodPresetEnum::Yesterday, new \DateTimeImmutable('2026-12-16 10:00', new \DateTimeZone('Europe/Paris')));
        $start = $period->start->getTimestamp();
        $end = $period->end->getTimestamp();

        return new ReportingRequest(
            new ActingUser(new UserId(1), true),
            $period,
            new ReportingDuration(86_400, 86_400),
            new ArchiveWindow($start, $end, new Collection([new TimeRange($start, $end)], TimeRange::class)),
        );
    }
}
