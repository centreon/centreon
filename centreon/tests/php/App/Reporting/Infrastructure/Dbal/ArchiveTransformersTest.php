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

use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Infrastructure\Dbal\ArchiveTotalsTransformer;
use App\Reporting\Infrastructure\Dbal\DailyArchiveTransformer;
use App\Reporting\Infrastructure\Dbal\HostArchiveTransformer;
use App\Reporting\Infrastructure\Dbal\MembersArchiveTransformer;
use App\Reporting\Infrastructure\Dbal\ServiceArchiveTransformer;
use PHPUnit\Framework\TestCase;

final class ArchiveTransformersTest extends TestCase
{
    public function testTheTotalsReadAColumnPerStatusAndPerKnownStatusAlerts(): void
    {
        $totals = (new ArchiveTotalsTransformer())->transform(['type' => ResourceTypeEnum::Service->value, 'row' => [
            'ok' => '100', 'warning' => '20.5', 'critical' => 0, 'unknown' => null, 'downtime' => '7', 'undetermined' => '3',
            'ok_alerts' => '1', 'warning_alerts' => '2', 'critical_alerts' => '0', 'unknown_alerts' => '4',
        ]]);

        self::assertSame(20.5, $totals->duration(AvailabilityStatusEnum::Warning));
        self::assertSame(0.0, $totals->duration(AvailabilityStatusEnum::Unknown));
        self::assertSame(130.5, $totals->totalDuration());
        self::assertSame(4, $totals->alerts(AvailabilityStatusEnum::Unknown));
    }

    public function testItRefusesANonNumericColumn(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new ArchiveTotalsTransformer())->transform(['type' => ResourceTypeEnum::Host->value, 'row' => ['up' => 'a lot']]);
    }

    public function testAHostRowNamesItsHost(): void
    {
        $archive = (new HostArchiveTransformer(new ArchiveTotalsTransformer()))->transform(['host_id' => '12', 'host_name' => 'web', 'up' => '5', 'up_alerts' => '1']);

        self::assertSame(12, $archive->host->id->value);
        self::assertSame('web', $archive->host->name);
        self::assertSame(1, $archive->archive->alerts(AvailabilityStatusEnum::Up));
    }

    public function testAServiceRowNamesItsServiceAndItsHost(): void
    {
        $archive = (new ServiceArchiveTransformer(new ArchiveTotalsTransformer()))->transform([
            'service_id' => 3, 'service_name' => 'Ping', 'host_id' => 12, 'host_name' => 'web', 'critical' => '9',
        ]);

        self::assertSame(3, $archive->service->id->value);
        self::assertSame('Ping', $archive->service->name);
        self::assertSame('web', $archive->service->host->name);
        self::assertSame(9.0, $archive->archive->duration(AvailabilityStatusEnum::Critical));
    }

    public function testADayRowHoldsItsBounds(): void
    {
        $day = (new DailyArchiveTransformer(new ArchiveTotalsTransformer()))->transform(['type' => ResourceTypeEnum::Host->value, 'row' => [
            'date_start' => '1762041600', 'date_end' => '1762128000', 'down' => '60',
        ]]);

        self::assertSame(1_762_041_600, $day->start);
        self::assertSame(1_762_128_000, $day->end);
        self::assertSame(60.0, $day->archive->totalDuration());
    }

    public function testTheMembersAreCountedWithTheirAverage(): void
    {
        $archive = (new MembersArchiveTransformer(new ArchiveTotalsTransformer()))->transform(['type' => ResourceTypeEnum::Host->value, 'row' => [
            'member_count' => '3', 'up' => '100.3333', 'up_alerts' => '2', 'undetermined' => null,
        ]]);

        self::assertSame(3, $archive->count);
        self::assertSame(100.3333, $archive->average->duration(AvailabilityStatusEnum::Up));
        self::assertSame(2, $archive->average->alerts(AvailabilityStatusEnum::Up));
        self::assertSame(0.0, $archive->average->duration(AvailabilityStatusEnum::Undetermined));
    }
}
