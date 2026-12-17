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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\Downtime;

use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeHostOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeResource;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeServiceOutput;
use App\Monitoring\Infrastructure\ApiPlatform\State\Downtime\DowntimeAt;
use App\Monitoring\Infrastructure\ApiPlatform\State\Downtime\DowntimeResourceTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\Monitoring\Infrastructure\Double\TestDowntimes;

final class DowntimeResourceTransformerTest extends TestCase
{
    // between the default start and end of TestDowntimes
    private const NOW = 1_700_005_000;

    public function testItExposesAHostDowntimeWithoutService(): void
    {
        $resource = $this->transform(TestDowntimes::downtime([
            'id' => 5,
            'author' => 'jdoe',
            'comment' => 'Disk replacement',
            'duration' => 3600,
        ]));

        self::assertSame(5, $resource->id);
        self::assertSame('host', $resource->resourceType);
        self::assertEquals(new DowntimeHostOutput(12, 'web-01'), $resource->host);
        self::assertNull($resource->service);
        self::assertSame('jdoe', $resource->author);
        self::assertSame('Disk replacement', $resource->comment);
        self::assertSame(1_700_000_000, $resource->entryTime?->getTimestamp());
        self::assertSame(TestDowntimes::START, $resource->startTime?->getTimestamp());
        self::assertSame(TestDowntimes::END, $resource->endTime?->getTimestamp());
        self::assertNull($resource->actualStartTime);
        self::assertNull($resource->actualEndTime);
        self::assertSame(3600, $resource->duration);
        self::assertTrue($resource->fixed);
        self::assertSame('scheduled', $resource->status);
        self::assertFalse($resource->isRecurrent);
        self::assertTrue($resource->isCancellable);
    }

    public function testAServiceIsNamedByItsDisplayNameAndKeepsItsDescription(): void
    {
        $resource = $this->transform(TestDowntimes::downtime([
            'resource' => new MonitoredResource(new MonitoredResourceId(12, 34), '_Module_Meta', 'meta_3', pollerId: 1, serviceDisplayName: 'Total traffic'),
        ]));

        self::assertSame('service', $resource->resourceType);
        self::assertEquals(new DowntimeServiceOutput(34, 'Total traffic', 'meta_3'), $resource->service);
    }

    public function testAServiceWithoutDisplayNameIsNamedByItsDescription(): void
    {
        $resource = $this->transform(TestDowntimes::downtime(['resource' => TestDowntimes::service()]));

        self::assertEquals(new DowntimeServiceOutput(34, 'ping', 'ping'), $resource->service);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideStatuses(): iterable
    {
        yield 'scheduled' => [[], 'scheduled'];

        yield 'in progress' => [['started' => true, 'actualStart' => TestDowntimes::START], 'in_progress'];

        yield 'finished' => [['started' => true, 'actualStart' => TestDowntimes::START, 'actualEnd' => self::NOW - 1], 'finished'];

        yield 'cancelled' => [['cancelled' => true], 'cancelled'];
    }

    /**
     * @param array<string, mixed> $with
     */
    #[DataProvider('provideStatuses')]
    public function testTheStatusIsTheOneTheDowntimeHasWhenItIsRead(array $with, string $expected): void
    {
        /** @phpstan-ignore argument.type (the keys are those of TestDowntimes::downtime()) */
        $resource = $this->transform(TestDowntimes::downtime($with));

        self::assertSame($expected, $resource->status);
    }

    public function testTheSameDowntimeFinishesWithTime(): void
    {
        $downtime = TestDowntimes::downtime();

        self::assertSame('scheduled', $this->transform($downtime, TestDowntimes::END - 1)->status);
        self::assertSame('finished', $this->transform($downtime, TestDowntimes::END)->status);
    }

    public function testItExposesTheActualTimesAndTheRecurrence(): void
    {
        $resource = $this->transform(TestDowntimes::downtime([
            'started' => true,
            'actualStart' => 1_700_004_000,
            'actualEnd' => 1_700_004_500,
            'fixed' => false,
            'comment' => '[Downtime cycle #3]Weekly backup',
        ]));

        self::assertSame(1_700_004_000, $resource->actualStartTime?->getTimestamp());
        self::assertSame(1_700_004_500, $resource->actualEndTime?->getTimestamp());
        self::assertFalse($resource->fixed);
        self::assertTrue($resource->isRecurrent);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function provideCancellations(): iterable
    {
        yield 'in progress' => [['started' => true], true];

        yield 'finished' => [['started' => true, 'actualEnd' => self::NOW - 1], false];

        yield 'its poller deleted' => [['started' => true, 'pollerId' => null], false];

        yield 'without engine id' => [['started' => true, 'internalId' => null], false];
    }

    /**
     * @param array<string, mixed> $with
     */
    #[DataProvider('provideCancellations')]
    public function testItTellsWhetherTheDowntimeMayBeCancelledAtTheTimeItWasRead(array $with, bool $expected): void
    {
        /** @phpstan-ignore argument.type (the keys are those of TestDowntimes::downtime()) */
        self::assertSame($expected, $this->transform(TestDowntimes::downtime($with))->isCancellable);
    }

    public function testTheTimesTheBrokerDidNotStoreAreLeftUnset(): void
    {
        $resource = $this->transform(TestDowntimes::downtime(['entry' => null, 'start' => null, 'end' => null]));

        self::assertNull($resource->entryTime);
        self::assertNull($resource->startTime);
        self::assertNull($resource->endTime);
        self::assertSame('finished', $resource->status);
    }

    private function transform(Downtime $downtime, int $now = self::NOW): DowntimeResource
    {
        return (new DowntimeResourceTransformer())->transform(new DowntimeAt($downtime, new \DateTimeImmutable('@' . $now)));
    }
}
