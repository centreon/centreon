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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\Media;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsageKindEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaUsageTest extends TestCase
{
    public function testTheKindsLeftOutCountZero(): void
    {
        $usage = new MediaUsage(['host_icon' => 2]);

        self::assertSame(2, $usage->count(MediaUsageKindEnum::HostIcon));
        foreach (MediaUsageKindEnum::cases() as $kind) {
            if ($kind !== MediaUsageKindEnum::HostIcon) {
                self::assertSame(0, $usage->count($kind), $kind->value);
            }
        }
    }

    public function testNoReferenceAtAll(): void
    {
        self::assertSame(0, (new MediaUsage())->total());
    }

    public function testTheTotalSumsEveryKind(): void
    {
        self::assertSame(6, (new MediaUsage(['host_icon' => 2, 'service_icon' => 3, 'dashboard_thumbnail' => 1]))->total());
    }

    /**
     * @return iterable<string, array{array<string, int>}>
     */
    public static function provideRefusedCounts(): iterable
    {
        yield 'an unknown kind' => [['host_logo' => 1]];

        yield 'a negative count' => [['host_icon' => -1]];
    }

    /**
     * @param array<value-of<MediaUsageKindEnum>, int> $counts
     */
    #[DataProvider('provideRefusedCounts')]
    public function testInvalidCountsAreRefused(array $counts): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaUsage($counts);
    }

    public function testAddingSumsKindByKindAndLeavesBothOperandsUnchanged(): void
    {
        $first = new MediaUsage(['host_icon' => 2, 'host_group_icon' => 1]);
        $second = new MediaUsage(['host_icon' => 1, 'service_severity_icon' => 4]);

        $sum = $first->add($second);

        self::assertSame(3, $sum->count(MediaUsageKindEnum::HostIcon));
        self::assertSame(1, $sum->count(MediaUsageKindEnum::HostGroupIcon));
        self::assertSame(4, $sum->count(MediaUsageKindEnum::ServiceSeverityIcon));
        self::assertSame(8, $sum->total());
        self::assertSame(3, $first->total());
        self::assertSame(5, $second->total());
    }
}
