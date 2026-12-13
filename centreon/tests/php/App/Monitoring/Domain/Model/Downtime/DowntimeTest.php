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

use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeCancellationRefusalEnum;
use App\Monitoring\Domain\Model\Downtime\DowntimeId;
use App\Monitoring\Domain\Model\Downtime\DowntimeStatusEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\Monitoring\Infrastructure\Double\TestDowntimes;

final class DowntimeTest extends TestCase
{
    private const NOW = 1_700_005_000;

    public function testItKeepsWhatTheBrokerStored(): void
    {
        $resource = new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', pollerId: 2);
        $times = array_map(static fn (int $timestamp): \DateTimeImmutable => new \DateTimeImmutable('@' . $timestamp), [1, 2, 3, 4, 5, 6]);

        $downtime = new Downtime(
            id: new DowntimeId(5),
            internalId: 81,
            resource: $resource,
            pollerId: 3,
            author: 'admin',
            comment: 'Disk replacement',
            entryTime: $times[0],
            startTime: $times[1],
            endTime: $times[2],
            actualStartTime: $times[3],
            actualEndTime: $times[4],
            deletionTime: $times[5],
            duration: 7200,
            fixed: false,
            started: true,
            cancelled: false,
        );

        self::assertSame(5, $downtime->id()->value);
        self::assertSame(81, $downtime->internalId);
        self::assertSame($resource, $downtime->resource);
        self::assertSame(3, $downtime->pollerId);
        self::assertSame('admin', $downtime->author);
        self::assertSame('Disk replacement', $downtime->comment);
        self::assertSame($times, [
            $downtime->entryTime,
            $downtime->startTime,
            $downtime->endTime,
            $downtime->actualStartTime,
            $downtime->actualEndTime,
            $downtime->deletionTime,
        ]);
        self::assertSame(7200, $downtime->duration);
        self::assertFalse($downtime->fixed);
        self::assertTrue($downtime->started);
        self::assertFalse($downtime->cancelled);
        self::assertFalse($downtime->isOnHost());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, DowntimeStatusEnum}>
     */
    public static function provideStatuses(): iterable
    {
        yield 'not started, window ahead' => [['start' => self::NOW + 10, 'end' => self::NOW + 100], DowntimeStatusEnum::Scheduled];

        // a flexible downtime waits within its window for the resource to fail
        yield 'not started, window open' => [['start' => self::NOW - 10, 'end' => self::NOW + 100, 'fixed' => false], DowntimeStatusEnum::Scheduled];

        yield 'not started, window ending now' => [['start' => self::NOW - 100, 'end' => self::NOW], DowntimeStatusEnum::Finished];

        // the broker stored no window: nothing is left of it
        yield 'not started, no end time' => [['start' => null, 'end' => null], DowntimeStatusEnum::Finished];

        yield 'started, no end time' => [['started' => true, 'end' => null], DowntimeStatusEnum::Finished];

        yield 'not started, window closed' => [['start' => self::NOW - 100, 'end' => self::NOW - 1], DowntimeStatusEnum::Finished];

        yield 'started, not ended' => [['started' => true, 'actualStart' => self::NOW - 10], DowntimeStatusEnum::InProgress];

        // a flexible downtime started late runs for its duration, past the end of its window
        yield 'started, window closed, not ended' => [['started' => true, 'end' => self::NOW - 1, 'fixed' => false], DowntimeStatusEnum::InProgress];

        yield 'started, its window ended just less than the stale delay ago' => [['started' => true, 'end' => self::NOW - Downtime::STALE_AFTER + 1], DowntimeStatusEnum::InProgress];

        // its engine never reported the end
        yield 'started, its window ended the stale delay ago' => [['started' => true, 'end' => self::NOW - Downtime::STALE_AFTER], DowntimeStatusEnum::Finished];

        yield 'started, its window ended long ago' => [['started' => true, 'start' => 1_000_000_000, 'end' => 1_000_003_600], DowntimeStatusEnum::Finished];

        yield 'started, then ended' => [['started' => true, 'actualEnd' => self::NOW - 1], DowntimeStatusEnum::Finished];

        yield 'started, then deleted' => [['started' => true, 'deletion' => self::NOW - 1], DowntimeStatusEnum::Finished];

        yield 'not started, deleted before its window' => [['start' => self::NOW + 10, 'end' => self::NOW + 100, 'deletion' => self::NOW - 1], DowntimeStatusEnum::Finished];

        yield 'cancelled before it started' => [['cancelled' => true, 'deletion' => self::NOW - 1], DowntimeStatusEnum::Cancelled];

        yield 'cancelled while in progress' => [['cancelled' => true, 'started' => true, 'actualEnd' => self::NOW - 1], DowntimeStatusEnum::Cancelled];

        yield 'cancelled, window ahead' => [['cancelled' => true, 'start' => self::NOW + 10, 'end' => self::NOW + 100], DowntimeStatusEnum::Cancelled];
    }

    /**
     * @param array<string, mixed> $with
     */
    #[DataProvider('provideStatuses')]
    public function testItsStatusFollowsTheBrokerFlagsAndTheClock(array $with, DowntimeStatusEnum $expected): void
    {
        /** @phpstan-ignore argument.type (the keys are those of TestDowntimes::downtime()) */
        self::assertSame($expected, TestDowntimes::downtime($with)->statusAt(new \DateTimeImmutable('@' . self::NOW)));
    }

    public function testOnlyTheScheduledAndInProgressStatusesAreActive(): void
    {
        self::assertSame(
            [DowntimeStatusEnum::Scheduled, DowntimeStatusEnum::InProgress],
            array_values(array_filter(DowntimeStatusEnum::cases(), static fn (DowntimeStatusEnum $status): bool => $status->isActive())),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, DowntimeCancellationRefusalEnum|null}>
     */
    public static function provideCancellations(): iterable
    {
        yield 'scheduled' => [['start' => self::NOW + 10, 'end' => self::NOW + 100], null];

        yield 'in progress' => [['started' => true], null];

        yield 'finished' => [['started' => true, 'actualEnd' => self::NOW - 1], DowntimeCancellationRefusalEnum::Over];

        yield 'cancelled' => [['cancelled' => true], DowntimeCancellationRefusalEnum::Over];

        yield 'started, stale' => [['started' => true, 'end' => self::NOW - Downtime::STALE_AFTER], DowntimeCancellationRefusalEnum::Over];

        // its engine id, unique only on its poller, would address nothing or another downtime
        yield 'in progress, its poller deleted' => [['started' => true, 'pollerId' => null], DowntimeCancellationRefusalEnum::PollerDeleted];

        yield 'in progress, without engine id' => [['started' => true, 'internalId' => null], DowntimeCancellationRefusalEnum::NoEngineId];

        // what is over is said first
        yield 'finished, its poller deleted' => [['actualEnd' => self::NOW - 1, 'pollerId' => null], DowntimeCancellationRefusalEnum::Over];
    }

    /**
     * @param array<string, mixed> $with
     */
    #[DataProvider('provideCancellations')]
    public function testOnlyAnActiveDowntimeOfAnExistingPollerCanBeCancelled(array $with, ?DowntimeCancellationRefusalEnum $expected): void
    {
        /** @phpstan-ignore argument.type (the keys are those of TestDowntimes::downtime()) */
        $downtime = TestDowntimes::downtime($with);
        $now = new \DateTimeImmutable('@' . self::NOW);

        self::assertSame($expected, $downtime->cancellationRefusalAt($now));
        self::assertSame(! $expected instanceof DowntimeCancellationRefusalEnum, $downtime->isCancellableAt($now));
    }

    public function testTheTimesTheBrokerDidNotStoreAreUnset(): void
    {
        $downtime = TestDowntimes::downtime(['entry' => null, 'start' => null, 'end' => null]);

        self::assertNull($downtime->entryTime);
        self::assertNull($downtime->startTime);
        self::assertNull($downtime->endTime);
    }

    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function provideComments(): iterable
    {
        yield 'the recurrent downtimes cron prefix' => ['[Downtime cycle #12]Weekly backup', true];

        yield 'no comment' => [null, false];

        yield 'a user comment' => ['Disk replacement', false];

        yield 'the prefix elsewhere' => ['See [Downtime cycle #12]', false];

        // the cron writes it in this case only
        yield 'the prefix in another case' => ['[downtime cycle #12]Weekly backup', false];
    }

    #[DataProvider('provideComments')]
    public function testItTellsWhetherARecurrentDowntimeScheduledIt(?string $comment, bool $expected): void
    {
        self::assertSame($expected, TestDowntimes::downtime(['comment' => $comment])->isRecurrent());
    }

    public function testItTellsWhetherItIsOnAHost(): void
    {
        self::assertTrue(TestDowntimes::downtime()->isOnHost());
        self::assertFalse(TestDowntimes::downtime(['resource' => TestDowntimes::service()])->isOnHost());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidDowntimes(): iterable
    {
        yield 'zero engine id' => [['internalId' => 0]];

        yield 'zero poller id' => [['pollerId' => 0]];

        yield 'negative duration' => [['duration' => -1]];
    }

    /**
     * @param array<string, mixed> $with
     */
    #[DataProvider('provideInvalidDowntimes')]
    public function testItRejectsAnInvalidDowntime(array $with): void
    {
        $this->expectException(\InvalidArgumentException::class);

        /** @phpstan-ignore argument.type (the keys are those of TestDowntimes::downtime()) */
        TestDowntimes::downtime($with);
    }
}
