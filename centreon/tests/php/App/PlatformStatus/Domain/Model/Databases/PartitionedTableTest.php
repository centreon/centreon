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

namespace Tests\App\PlatformStatus\Domain\Model\Databases;

use App\PlatformStatus\Domain\Model\Databases\PartitionedTable;
use App\PlatformStatus\Domain\Model\Databases\PartitioningStateEnum;
use App\PlatformStatus\Domain\Model\Databases\TablePartition;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PartitionedTableTest extends TestCase
{
    /** Before the daily task, which runs at 4. */
    private const NOW = '2027-01-10T03:00:00+00:00';

    /**
     * @return iterable<string, array{list<string|null>, PartitioningStateEnum}>
     */
    public static function provideStates(): iterable
    {
        yield 'every day ahead' => [['2027-01-10', '2027-01-20', null], PartitioningStateEnum::UpToDate];

        yield 'the daily task of today has yet to run' => [['2027-01-10', '2027-01-19', null], PartitioningStateEnum::UpToDate];

        yield 'the daily task missed a day' => [['2027-01-10', '2027-01-18', null], PartitioningStateEnum::Late];

        yield 'a partition for today only' => [['2027-01-10', '2027-01-11', null], PartitioningStateEnum::Late];

        yield 'no partition for today' => [['2027-01-09', '2027-01-10', null], PartitioningStateEnum::Stopped];

        yield 'only the last partition' => [[null], PartitioningStateEnum::Stopped];

        yield 'no last partition' => [['2027-01-10', '2027-01-20'], PartitioningStateEnum::UpToDate];

        yield 'not partitioned' => [[], PartitioningStateEnum::NotPartitioned];
    }

    /**
     * @param list<string|null> $ends
     */
    #[DataProvider('provideStates')]
    public function testItTellsWhetherTheNextDaysArePrepared(array $ends, PartitioningStateEnum $expected): void
    {
        self::assertSame($expected, $this->table($ends)->state(new \DateTimeImmutable(self::NOW)));
    }

    public function testItIsNotLateWhenItPreparesOneDayOnly(): void
    {
        $table = $this->table(['2027-01-11', null], preparedDays: 1);

        self::assertSame(PartitioningStateEnum::UpToDate, $table->state(new \DateTimeImmutable(self::NOW)));
    }

    /**
     * @return iterable<string, array{string|null, int|null, bool}>
     */
    public static function provideOldestDays(): iterable
    {
        yield 'within the retention' => ['2027-01-01', 30, false];

        yield 'dropped tonight' => ['2026-12-10', 30, false];

        yield 'older than the retention' => ['2026-12-08', 30, true];

        yield 'never dropped' => ['2020-01-01', null, false];

        yield 'only the last partition' => [null, 30, false];
    }

    #[DataProvider('provideOldestDays')]
    public function testItTellsWhetherTheOldDaysAreDropped(?string $oldestEnd, ?int $retentionInDays, bool $expected): void
    {
        $table = $this->table([$oldestEnd, '2027-01-20', null], $retentionInDays);
        if ($oldestEnd === null) {
            $table = $this->table([null], $retentionInDays);
        }

        self::assertSame($expected, $table->isCleaningLate(new \DateTimeImmutable(self::NOW)));
    }

    /**
     * @param list<string|null> $ends
     */
    private function table(array $ends, ?int $retentionInDays = 365, int $preparedDays = 10): PartitionedTable
    {
        return new PartitionedTable('data_bin', $retentionInDays, $preparedDays, new Collection(
            array_map(
                static fn (?string $end): TablePartition => new TablePartition(
                    name: $end === null ? 'pmax' : 'p' . str_replace('-', '', $end),
                    endsAt: $end === null ? null : new \DateTimeImmutable($end . 'T00:00:00+00:00'),
                    rowCount: 0,
                    dataSize: 16384,
                    indexSize: 16384,
                ),
                $ends,
            ),
            TablePartition::class,
        ));
    }
}
