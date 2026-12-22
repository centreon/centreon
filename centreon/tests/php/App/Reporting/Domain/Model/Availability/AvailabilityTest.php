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

namespace Tests\App\Reporting\Domain\Model\Availability;

use App\Reporting\Domain\Model\Availability\ArchiveTotals;
use App\Reporting\Domain\Model\Availability\Availability;
use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Availability\StatusAvailability;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use PHPUnit\Framework\TestCase;

final class AvailabilityTest extends TestCase
{
    private const WEEK = 604_800;

    public function testTheTimeTheArchiveMissesIsUndeterminedAndThePercentagesAreRoundedAsOnTheLegacyPages(): void
    {
        $availability = Availability::overPeriod($this->hostArchive(), new ReportingDuration(self::WEEK, self::WEEK));

        // 604800 - (400000 + 50000 + 10000 + 20000): the archived undetermined time is replaced, not added
        self::assertSame(
            [
                ['up', 400_000.0, 66.14, 86.96, 3],
                ['down', 50_000.0, 8.27, 10.87, 5],
                ['unreachable', 10_000.0, 1.65, 2.17, 1],
                ['downtime', 20_000.0, 3.31, null, null],
                ['undetermined', 124_800.0, 20.63, null, null],
            ],
            $this->rows($availability),
        );
        self::assertSame(9, $availability->totalAlerts);
        self::assertSame((float) self::WEEK, $availability->totalDuration());
    }

    public function testAPeriodWithoutReportingDayIsUndeterminedForItsWholeTime(): void
    {
        $availability = Availability::overPeriod($this->hostArchive(), new ReportingDuration(0, 172_800));

        self::assertSame(
            [
                ['up', 0.0, 0.0, 0.0, 3],
                ['down', 0.0, 0.0, 0.0, 5],
                ['unreachable', 0.0, 0.0, 0.0, 1],
                ['downtime', 0.0, 0.0, null, null],
                ['undetermined', 172_800.0, 100.0, null, null],
            ],
            $this->rows($availability),
        );
    }

    public function testTheUndeterminedTimeNeverGoesNegativeWhenTheArchiveHoldsMoreThanThePeriod(): void
    {
        $archive = ArchiveTotals::of(ResourceTypeEnum::Service, ['ok' => 50_000, 'critical' => 50_000], []);

        $availability = Availability::overPeriod($archive, new ReportingDuration(86_400, 86_400));

        self::assertSame(0.0, $availability->status(AvailabilityStatusEnum::Undetermined)->duration);
        self::assertSame(50.0, $availability->status(AvailabilityStatusEnum::Ok)->percentage);
    }

    public function testADayAsArchivedKeepsItsUndeterminedTime(): void
    {
        $archive = ArchiveTotals::of(ResourceTypeEnum::Host, ['up' => 60_000, 'undetermined' => 20_000, 'downtime' => 6_400], ['up' => 1]);

        self::assertSame(
            [
                ['up', 60_000.0, 69.44, 100.0, 1],
                ['down', 0.0, 0.0, 0.0, 0],
                ['unreachable', 0.0, 0.0, 0.0, 0],
                ['downtime', 6_400.0, 7.41, null, null],
                ['undetermined', 20_000.0, 23.15, null, null],
            ],
            $this->rows(Availability::asArchived($archive)),
        );
    }

    public function testTheAverageMemberKeepsTheUndeterminedTimeAveragedOverTheMembers(): void
    {
        // two members: one archived for the whole week, one never
        $average = ArchiveTotals::of(
            ResourceTypeEnum::Host,
            ['up' => 200_000, 'down' => 25_000, 'unreachable' => 5_000, 'downtime' => 10_000, 'undetermined' => 364_800],
            ['up' => 3, 'down' => 5, 'unreachable' => 1],
        );

        $availability = Availability::ofAverageMember(new MembersArchive(2, $average), new ReportingDuration(self::WEEK, self::WEEK));

        self::assertSame(
            [
                ['up', 200_000.0, 33.07, 86.96, 3],
                ['down', 25_000.0, 4.13, 10.87, 5],
                ['unreachable', 5_000.0, 0.83, 2.17, 1],
                ['downtime', 10_000.0, 1.65, null, null],
                ['undetermined', 364_800.0, 60.32, null, null],
            ],
            $this->rows($availability),
        );
        self::assertSame(9, $availability->totalAlerts);
    }

    public function testASetWithoutMemberIsUndeterminedAsOnTheLegacyPages(): void
    {
        $availability = Availability::ofAverageMember(MembersArchive::none(ResourceTypeEnum::Service), new ReportingDuration(36_000, 86_400));

        self::assertSame(
            [
                ['ok', 0.0, 0.0, 0.0, 0],
                ['warning', 0.0, 0.0, 0.0, 0],
                ['critical', 0.0, 0.0, 0.0, 0],
                ['unknown', 0.0, 0.0, 0.0, 0],
                ['downtime', 0.0, 0.0, null, null],
                ['undetermined', 36_000.0, 100.0, null, null],
            ],
            $this->rows($availability),
        );
    }

    public function testTheAverageMemberIsUndeterminedForAPeriodWithoutReportingDay(): void
    {
        $availability = Availability::ofAverageMember(
            new MembersArchive(3, ArchiveTotals::none(ResourceTypeEnum::Host)),
            new ReportingDuration(0, 172_800),
        );

        self::assertSame(172_800.0, $availability->status(AvailabilityStatusEnum::Undetermined)->duration);
        self::assertSame(100.0, $availability->status(AvailabilityStatusEnum::Undetermined)->percentage);
    }

    public function testItRefusesAStatusOfAnotherType(): void
    {
        $availability = Availability::asArchived(ArchiveTotals::none(ResourceTypeEnum::Host));

        $this->expectException(\InvalidArgumentException::class);

        $availability->status(AvailabilityStatusEnum::Ok);
    }

    private function hostArchive(): ArchiveTotals
    {
        return ArchiveTotals::of(
            ResourceTypeEnum::Host,
            ['up' => 400_000, 'down' => 50_000, 'unreachable' => 10_000, 'undetermined' => 4_000, 'downtime' => 20_000],
            ['up' => 3, 'down' => 5, 'unreachable' => 1],
        );
    }

    /**
     * @return list<array{string, float, float, ?float, ?int}>
     */
    private function rows(Availability $availability): array
    {
        return array_values(array_map(
            static fn (StatusAvailability $status): array => [
                $status->status->value,
                $status->duration,
                $status->percentage,
                $status->percentageOfKnownTime,
                $status->alerts,
            ],
            $availability->statuses->toArray(),
        ));
    }
}
