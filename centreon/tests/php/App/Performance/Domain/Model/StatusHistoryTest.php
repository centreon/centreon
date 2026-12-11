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

namespace Tests\App\Performance\Domain\Model;

use App\Performance\Domain\Model\GraphService;
use App\Performance\Domain\Model\ServiceStatusEnum;
use App\Performance\Domain\Model\StatusHistory;
use App\Performance\Domain\Model\StatusSegment;
use App\Performance\Domain\Model\TimeWindow;
use PHPUnit\Framework\TestCase;

/**
 * How status changes are cut into segments, bounded by the first known state and by now.
 */
final class StatusHistoryTest extends TestCase
{
    private const START = 1_000_000;
    private const END = 1_010_000;

    public function testTheStateBeforeTheWindowLastsUntilTheFirstChange(): void
    {
        self::assertSame(
            [['ok', 0, 2000], ['critical', 2000, 5000], ['ok', 5000, 10000]],
            $this->segments(ServiceStatusEnum::Ok, [[2000, ServiceStatusEnum::Critical], [5000, ServiceStatusEnum::Ok]]),
        );
    }

    public function testRepeatedStatesMakeOneSegment(): void
    {
        self::assertSame(
            [['warning', 0, 10000]],
            $this->segments(ServiceStatusEnum::Warning, [[1000, ServiceStatusEnum::Warning], [3000, ServiceStatusEnum::Warning]]),
        );
    }

    public function testNothingIsDrawnBeforeTheFirstKnownState(): void
    {
        self::assertSame(
            [['unknown', 4000, 7000], ['ok', 7000, 10000]],
            $this->segments(null, [[4000, ServiceStatusEnum::Unknown], [7000, ServiceStatusEnum::Ok]]),
        );
        self::assertSame([], $this->segments(null, []));
    }

    public function testAChangeAtTheStartReplacesThePreviousState(): void
    {
        self::assertSame([['critical', 0, 10000]], $this->segments(ServiceStatusEnum::Ok, [[0, ServiceStatusEnum::Critical]]));
    }

    public function testNothingIsDrawnAfterNow(): void
    {
        self::assertSame(
            [['ok', 0, 6000]],
            $this->segments(ServiceStatusEnum::Ok, [[8000, ServiceStatusEnum::Critical]], now: 6000),
        );
    }

    public function testTheChangesComeInTimeOrder(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->segments(ServiceStatusEnum::Ok, [[200, ServiceStatusEnum::Critical], [100, ServiceStatusEnum::Ok]]);
    }

    /**
     * @param list<array{int, ServiceStatusEnum}> $changes offsets from the start of the window
     *
     * @return list<array{string, int, int}> status and offsets of each segment
     */
    private function segments(?ServiceStatusEnum $initial, array $changes, int $now = 1_000_000_000): array
    {
        $history = StatusHistory::fromChanges(
            new GraphService(1, 2, 'host', 3, 'service'),
            $initial,
            array_map(static fn (array $change): array => [self::START + $change[0], $change[1]], $changes),
            new TimeWindow(new \DateTimeImmutable('@' . self::START), new \DateTimeImmutable('@' . self::END)),
            new \DateTimeImmutable('@' . (self::START + $now)),
        );

        return array_map(
            static fn (StatusSegment $segment): array => [
                $segment->status->label(),
                $segment->start->getTimestamp() - self::START,
                $segment->end->getTimestamp() - self::START,
            ],
            $history->segments,
        );
    }
}
