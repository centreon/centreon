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

namespace Tests\App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\Dbal\DbalDowntimeRepository;
use App\Monitoring\Infrastructure\Dbal\DowntimeTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type DowntimeRowTypeAlias from DbalDowntimeRepository
 */
final class DowntimeTransformerTest extends TestCase
{
    public function testItBuildsAServiceDowntimeFromTheRow(): void
    {
        $downtime = (new DowntimeTransformer())->transform($this->row());

        self::assertSame(5, $downtime->id()->value);
        self::assertSame(81, $downtime->internalId);
        self::assertEquals(new MonitoredResourceId(12, 34), $downtime->resource->id);
        self::assertSame('web-01', $downtime->resource->hostName);
        self::assertSame('meta_3', $downtime->resource->serviceDescription);
        self::assertSame('Total traffic', $downtime->resource->serviceDisplayName);
        // the poller monitoring the host now, and the one holding the downtime, may differ
        self::assertSame(4, $downtime->resource->pollerId);
        self::assertSame(2, $downtime->pollerId);
        self::assertSame('admin', $downtime->author);
        self::assertSame('Disk replacement', $downtime->comment);
        self::assertSame(1_700_000_000, $downtime->entryTime?->getTimestamp());
        self::assertSame(1_700_003_600, $downtime->startTime?->getTimestamp());
        self::assertSame(1_700_007_200, $downtime->endTime?->getTimestamp());
        self::assertSame(1_700_003_700, $downtime->actualStartTime?->getTimestamp());
        self::assertSame(1_700_004_000, $downtime->actualEndTime?->getTimestamp());
        self::assertSame(1_700_004_001, $downtime->deletionTime?->getTimestamp());
        self::assertSame(1800, $downtime->duration);
        self::assertFalse($downtime->fixed);
        self::assertTrue($downtime->started);
        self::assertFalse($downtime->cancelled);
    }

    public function testAServiceIdOfZeroMakesAHostDowntime(): void
    {
        $downtime = (new DowntimeTransformer())->transform($this->row([
            'service_id' => '0',
            // a host downtime row joins no service: these are ignored even when set
            'service_description' => 'ping',
            'service_display_name' => 'Ping',
        ]));

        self::assertTrue($downtime->isOnHost());
        self::assertEquals(new MonitoredResourceId(12), $downtime->resource->id);
        self::assertNull($downtime->resource->serviceDescription);
        self::assertNull($downtime->resource->serviceDisplayName);
    }

    /**
     * @return iterable<string, array{int|string|null}>
     */
    public static function provideUnreachedTimes(): iterable
    {
        yield 'null' => [null];

        yield 'zero' => ['0'];
    }

    #[DataProvider('provideUnreachedTimes')]
    public function testATimeNotReachedYetOrNeverSetIsUnsetNot1970(int|string|null $value): void
    {
        $downtime = (new DowntimeTransformer())->transform($this->row([
            'entry_time' => $value,
            'start_time' => $value,
            'end_time' => $value,
            'actual_start_time' => $value,
            'actual_end_time' => $value,
            'deletion_time' => $value,
        ]));

        self::assertNull($downtime->entryTime);
        self::assertNull($downtime->startTime);
        self::assertNull($downtime->endTime);
        self::assertNull($downtime->actualStartTime);
        self::assertNull($downtime->actualEndTime);
        self::assertNull($downtime->deletionTime);
    }

    public function testADeletedPollerAndAMissingEngineIdAreUnset(): void
    {
        $downtime = (new DowntimeTransformer())->transform($this->row(['poller_id' => null, 'internal_id' => null]));

        self::assertNull($downtime->pollerId);
        self::assertNull($downtime->internalId);
        self::assertSame(4, $downtime->resource->pollerId);
    }

    public function testEmptyValuesAreReadAsUnset(): void
    {
        $downtime = (new DowntimeTransformer())->transform($this->row(['author' => '', 'service_display_name' => '', 'comment_data' => null]));

        self::assertNull($downtime->author);
        self::assertNull($downtime->resource->serviceDisplayName);
        self::assertNull($downtime->comment);
    }

    /**
     * @return iterable<string, array{int|string|null, bool}>
     */
    public static function provideFlags(): iterable
    {
        yield 'one' => ['1', true];

        yield 'zero' => ['0', false];

        yield 'unset' => [null, false];
    }

    #[DataProvider('provideFlags')]
    public function testOnlyAFlagOfOneIsSet(int|string|null $flag, bool $expected): void
    {
        $downtime = (new DowntimeTransformer())->transform($this->row(['fixed' => $flag, 'started' => $flag, 'cancelled' => $flag]));

        self::assertSame([$expected, $expected, $expected], [$downtime->fixed, $downtime->started, $downtime->cancelled]);
    }

    public function testAnUnsetDurationReadsAsZero(): void
    {
        self::assertSame(0, (new DowntimeTransformer())->transform($this->row(['duration' => null]))->duration);
    }

    /**
     * @param array<string, int|string|null> $overrides
     *
     * @return DowntimeRowTypeAlias
     */
    private function row(array $overrides = []): array
    {
        // @phpstan-ignore return.type (the overrides only replace values of the row's own keys)
        return [
            'downtime_id' => '5',
            'internal_id' => '81',
            'host_id' => '12',
            'service_id' => '34',
            'author' => 'admin',
            'comment_data' => 'Disk replacement',
            'entry_time' => '1700000000',
            'start_time' => '1700003600',
            'end_time' => '1700007200',
            'actual_start_time' => '1700003700',
            'actual_end_time' => '1700004000',
            'deletion_time' => '1700004001',
            'duration' => '1800',
            'fixed' => '0',
            'started' => '1',
            'cancelled' => '0',
            'poller_id' => '2',
            'host_name' => 'web-01',
            'host_poller_id' => '4',
            'service_description' => 'meta_3',
            'service_display_name' => 'Total traffic',
            ...$overrides,
        ];
    }
}
