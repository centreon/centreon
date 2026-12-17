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

namespace Tests\App\Monitoring\Domain\Model\Downtime;

use App\Monitoring\Domain\Exception\InvalidDowntimeWindowException;
use App\Monitoring\Domain\Model\Downtime\DowntimeWindow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DowntimeWindowTest extends TestCase
{
    private const NOW = 1_700_000_000;

    public function testAFixedDowntimeLastsItsWholeWindow(): void
    {
        $window = DowntimeWindow::fixed($this->at(self::NOW + 60), $this->at(self::NOW + 7260), $this->at(self::NOW));

        self::assertTrue($window->fixed);
        self::assertSame(7200, $window->duration);
        self::assertSame(self::NOW + 60, $window->start->getTimestamp());
        self::assertSame(self::NOW + 7260, $window->end->getTimestamp());
    }

    public function testAFlexibleDowntimeKeepsItsDuration(): void
    {
        $window = DowntimeWindow::flexible($this->at(self::NOW - 60), $this->at(self::NOW + 7200), 1800, $this->at(self::NOW));

        self::assertFalse($window->fixed);
        self::assertSame(1800, $window->duration);
    }

    public function testAFlexibleDowntimeMayLastItsWholeWindow(): void
    {
        self::assertSame(7200, DowntimeWindow::flexible($this->at(self::NOW), $this->at(self::NOW + 7200), 7200, $this->at(self::NOW))->duration);
    }

    public function testADowntimeMayEndJustBeforeTheYear2100(): void
    {
        $window = DowntimeWindow::fixed($this->at(self::NOW), new \DateTimeImmutable('2099-12-31T23:59:59Z'), $this->at(self::NOW));

        self::assertSame(DowntimeWindow::END_LIMIT - 1, $window->end->getTimestamp());
    }

    public function testADowntimeMayStartAtTheFirstSecondOf1970(): void
    {
        self::assertSame(0, DowntimeWindow::fixed($this->at(0), $this->at(self::NOW + 60), $this->at(self::NOW))->start->getTimestamp());
    }

    public function testTheEndLimitIsTheFirstSecondOf2100(): void
    {
        self::assertSame((new \DateTimeImmutable('2100-01-01T00:00:00Z'))->getTimestamp(), DowntimeWindow::END_LIMIT);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function provideWindowsOverAlready(): iterable
    {
        yield 'ending now' => [self::NOW - 60, self::NOW];

        yield 'ending in the past' => [self::NOW - 60, self::NOW - 30];
    }

    #[DataProvider('provideWindowsOverAlready')]
    public function testItRefusesAWindowOverAlreadyNamingTheEndTime(int $start, int $end): void
    {
        try {
            DowntimeWindow::fixed($this->at($start), $this->at($end), $this->at(self::NOW));
            self::fail('The window must be refused.');
        } catch (InvalidDowntimeWindowException $exception) {
            self::assertSame(['endTime' => true], $exception->criteria);
            self::assertSame('The end time must be in the future.', $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{int, int, int|null, bool, string}>
     */
    public static function provideMalformedWindows(): iterable
    {
        yield 'ending when it starts' => [self::NOW + 60, self::NOW + 60, null, true, 'The end time must be after the start time.'];

        yield 'ending before it starts' => [self::NOW + 60, self::NOW + 30, null, true, 'The end time must be after the start time.'];

        yield 'starting before 1970' => [-1, self::NOW + 60, null, true, 'The start time cannot be before 1970.'];

        yield 'ending in 2100' => [self::NOW, DowntimeWindow::END_LIMIT, null, true, 'The end time must be before the year 2100.'];

        yield 'flexible without duration' => [self::NOW, self::NOW + 60, null, false, 'A flexible downtime needs a duration.'];

        yield 'flexible of no duration' => [self::NOW, self::NOW + 60, 0, false, 'The duration must be a positive number of seconds.'];

        yield 'flexible with a negative duration' => [self::NOW, self::NOW + 60, -60, false, 'The duration must be a positive number of seconds.'];

        yield 'flexible longer than its window' => [self::NOW, self::NOW + 60, 61, false, 'A flexible downtime cannot last longer than its window.'];
    }

    /**
     * The request validation refuses these first: reaching the domain, they are a broken invariant.
     */
    #[DataProvider('provideMalformedWindows')]
    public function testItAssertsTheShapeOfTheWindow(int $start, int $end, ?int $duration, bool $fixed, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $fixed
            ? DowntimeWindow::fixed($this->at($start), $this->at($end), $this->at(self::NOW))
            : DowntimeWindow::flexible($this->at($start), $this->at($end), $duration, $this->at(self::NOW));
    }

    private function at(int $timestamp): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@' . $timestamp);
    }
}
