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

use App\Performance\Domain\Model\TimeWindow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

/**
 * The bounds of a time window, which keep one request from asking rrdtool for an arbitrarily long export.
 */
final class TimeWindowTest extends TestCase
{
    public function testItAcceptsAWindowOfExactlyTheLongestLength(): void
    {
        $start = new \DateTimeImmutable('2026-01-01T00:00:00Z');
        $window = new TimeWindow($start, $start->modify('+' . TimeWindow::MAX_DAYS . ' days'));

        self::assertSame($start, $window->start);
    }

    #[DataProvider('invalidWindows')]
    public function testItRejectsAnInvalidWindow(string $start, string $end): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TimeWindow(new \DateTimeImmutable($start), new \DateTimeImmutable($end));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidWindows(): iterable
    {
        yield 'end before start' => ['2026-12-10T00:00:00Z', '2026-12-09T00:00:00Z'];

        yield 'empty' => ['2026-12-10T00:00:00Z', '2026-12-10T00:00:00Z'];

        yield 'one second too long' => ['2026-01-01T00:00:00Z', '2027-02-05T00:00:01Z'];

        yield 'before 1970' => ['1969-12-31T23:59:59Z', '1970-01-02T00:00:00Z'];
    }
}
