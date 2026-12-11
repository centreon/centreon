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

namespace Tests\App\Performance\Infrastructure\Dbal;

use App\Performance\Domain\Model\DisplayTypeEnum;
use App\Performance\Domain\Model\SamplingIntervalEnum;
use App\Performance\Infrastructure\Dbal\SavedGraphTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reading a stored graph: optional display keys default, and any unreadable column makes the row unreadable.
 */
final class SavedGraphTransformerTest extends TestCase
{
    public function testARowIsReadWithItsDisplayAndItsRange(): void
    {
        $graph = (new SavedGraphTransformer())->transform($this->row([
            'time_period' => null,
            'period_start' => '1796900000',
            'period_end' => '1796903600',
            'display' => '{"interval":"1h","bar_interval":"15m","aggregation":"max","type":"bar","curve":"step",'
                . '"series":[{"metric_id":12,"type":"line","curve":"natural"},{"metric_id":99,"type":"area","curve":"linear"}],'
                . '"show_thresholds":true}',
        ]));

        self::assertSame(3, $graph->id);
        self::assertSame(7, $graph->ownerId);
        self::assertSame([12, 13], $graph->metricIds);
        self::assertNull($graph->timePeriod);
        self::assertSame(1796900000, $graph->customPeriod?->start->getTimestamp());
        self::assertSame(SamplingIntervalEnum::FifteenMinutes, $graph->display?->barInterval);
        self::assertSame(DisplayTypeEnum::Bar, $graph->display->type);
        self::assertTrue($graph->display->showThresholds);
        // the series of a metric no longer in the graph is dropped
        self::assertSame([12], array_map(static fn ($series): int => $series->metricId, $graph->display->series));
    }

    public function testTheDisplayKeysAddedLaterDefault(): void
    {
        $graph = (new SavedGraphTransformer())->transform($this->row([
            'display' => '{"interval":"auto","aggregation":"avg","type":"template","curve":"natural","series":[]}',
        ]));

        self::assertSame(SamplingIntervalEnum::Auto, $graph->display?->barInterval);
        self::assertFalse($graph->display->showThresholds);
        self::assertSame('last_24_h', $graph->timePeriod);
        self::assertNull($graph->customPeriod);
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('provideUnreadableRows')]
    public function testARowThatCannotBeReadThrows(array $change): void
    {
        $this->expectException(\Throwable::class);

        (new SavedGraphTransformer())->transform($this->row($change));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideUnreadableRows(): iterable
    {
        yield 'metric ids not json' => [['metric_ids' => 'not json']];

        yield 'metric ids not integers' => [['metric_ids' => '["12"]']];

        yield 'display not json' => [['display' => '{']];

        yield 'display missing a key' => [['display' => '{"interval":"3h"}']];

        yield 'display with an unknown type' => [['display' => '{"interval":"auto","aggregation":"avg","type":"pie","curve":"natural","series":[]}']];

        yield 'range ending before it starts' => [['time_period' => null, 'period_start' => 2000, 'period_end' => 1000]];

        yield 'range and relative period at once' => [['period_start' => 1000, 'period_end' => 2000]];

        yield 'half a range' => [['time_period' => null, 'period_start' => 1000]];

        yield 'no name' => [['name' => null]];
    }

    /**
     * @param array<string, mixed> $change
     *
     * @return array<string, mixed>
     */
    private function row(array $change = []): array
    {
        return $change + [
            'id' => '3',
            'contact_id' => '7',
            'name' => 'Latency',
            'metric_ids' => '[12,13]',
            'time_period' => 'last_24_h',
            'period_start' => null,
            'period_end' => null,
            'display' => null,
            'created_at' => '1796900000',
            'updated_at' => '1796900100',
        ];
    }
}
