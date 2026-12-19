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
use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use PHPUnit\Framework\TestCase;

final class ArchiveTotalsTest extends TestCase
{
    public function testAMissingStatusSpentNoTimeAndRaisedNoAlert(): void
    {
        $archive = ArchiveTotals::of(ResourceTypeEnum::Service, ['ok' => 100, 'downtime' => 20, 'undetermined' => 5], ['warning' => 2]);

        self::assertSame(100.0, $archive->duration(AvailabilityStatusEnum::Ok));
        self::assertSame(0.0, $archive->duration(AvailabilityStatusEnum::Critical));
        self::assertSame(2, $archive->alerts(AvailabilityStatusEnum::Warning));
        self::assertSame(0, $archive->alerts(AvailabilityStatusEnum::Ok));
        self::assertSame(0, $archive->alerts(AvailabilityStatusEnum::Downtime));
        self::assertSame(100.0, $archive->knownDuration());
        self::assertSame(125.0, $archive->totalDuration());
    }

    public function testNothingArchivedSpentNoTime(): void
    {
        $archive = ArchiveTotals::none(ResourceTypeEnum::Host);

        self::assertSame(0.0, $archive->totalDuration());
        self::assertSame(0, $archive->alerts(AvailabilityStatusEnum::Down));
    }

    public function testItRefusesAStatusOfAnotherType(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ArchiveTotals::of(ResourceTypeEnum::Host, ['ok' => 1], []);
    }

    public function testItRefusesTheAlertsOfAStatusThatRaisesNone(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ArchiveTotals::of(ResourceTypeEnum::Host, [], ['downtime' => 1]);
    }

    public function testItRefusesANegativeDuration(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ArchiveTotals::of(ResourceTypeEnum::Host, ['up' => -1], []);
    }

    public function testItRefusesANegativeAlertCount(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ArchiveTotals::of(ResourceTypeEnum::Host, [], ['up' => -1]);
    }

    public function testItRefusesToReadAStatusOfAnotherType(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ArchiveTotals::none(ResourceTypeEnum::Host)->duration(AvailabilityStatusEnum::Ok);
    }
}
