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

use App\Performance\Domain\Model\SavedGraph;
use App\Performance\Domain\Model\TimeWindow;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The invariants of a saved graph: one kind of period at a time, and consistent dates.
 */
final class SavedGraphTest extends TestCase
{
    public function testAGraphShowsARelativePeriodOrARangeOfDatesNotBoth(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SavedGraph::create(1, 'Latency', [1], 'last_24_h', null, new \DateTimeImmutable(), $this->range());
    }

    public function testChangingThePeriodReplacesTheOtherKind(): void
    {
        $graph = SavedGraph::create(1, 'Latency', [1], 'last_24_h', null, new \DateTimeImmutable())->withId(7);

        $onARange = $graph->change('Latency', [1], null, null, new \DateTimeImmutable(), $this->range());
        self::assertNull($onARange->timePeriod);
        self::assertEquals($this->range(), $onARange->customPeriod);

        $relativeAgain = $onARange->change('Latency', [1], 'last_7_days', null, new \DateTimeImmutable());
        self::assertSame('last_7_days', $relativeAgain->timePeriod);
        self::assertNull($relativeAgain->customPeriod);
    }

    public function testAGraphIsNotUpdatedBeforeItWasCreated(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SavedGraph(
            7,
            1,
            'Latency',
            [1],
            'last_24_h',
            new \DateTimeImmutable('2026-12-10T08:00:00Z'),
            new \DateTimeImmutable('2026-12-10T07:59:59Z'),
        );
    }

    private function range(): TimeWindow
    {
        return new TimeWindow(new \DateTimeImmutable('2026-12-10T08:00:00Z'), new \DateTimeImmutable('2026-12-10T20:00:00Z'));
    }
}
