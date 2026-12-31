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

namespace Tests\App\Monitoring\Domain\Model\HostGroupHealth;

use App\Monitoring\Domain\Model\HostGroupHealth\HostCounts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class HostCountsTest extends TestCase
{
    public function testItTotalsTheHostsOfEveryColour(): void
    {
        self::assertSame(15, (new HostCounts(critical: 1, warning: 2, unknown: 3, pending: 4, okCount: 5))->total());
    }

    public function testNoneCountsNothing(): void
    {
        self::assertSame(0, HostCounts::none()->total());
    }

    /**
     * @param array{int, int, int, int, int} $counts
     */
    #[DataProvider('negativeCounts')]
    public function testItRejectsANegativeCount(array $counts): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HostCounts(...$counts);
    }

    /**
     * @return iterable<string, array{array{int, int, int, int, int}}>
     */
    public static function negativeCounts(): iterable
    {
        yield 'critical' => [[-1, 0, 0, 0, 0]];

        yield 'warning' => [[0, -1, 0, 0, 0]];

        yield 'unknown' => [[0, 0, -1, 0, 0]];

        yield 'pending' => [[0, 0, 0, -1, 0]];

        yield 'ok' => [[0, 0, 0, 0, -1]];
    }
}
