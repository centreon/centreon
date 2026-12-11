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

namespace Tests\App\Performance\Infrastructure\ApiPlatform\State\SavedGraph;

use Tests\App\Performance\Infrastructure\ApiPlatform\PerformanceApiTestCase;
use Webmozart\Assert\Assert;

/**
 * Changing a graph through the HTTP API: what a PATCH keeps, replaces or refuses.
 */
final class UpdateSavedGraphProcessorTest extends PerformanceApiTestCase
{
    public function testTheOwnerChangesTheirGraph(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $rta = $this->metricIds['a-ping-rta'];
        $id = $this->savedGraphId(['name' => 'Latency', 'metric_ids' => [$this->metricIds['a-ping-pl'], $rta], 'time_period' => 'last_24_h']);

        $changed = $this->patch($id, ['name' => 'Round trip', 'metric_ids' => [$rta], 'time_period' => null]);
        self::assertResponseIsSuccessful();
        // null values are left out of the output
        self::assertSame(['Round trip', [$rta], null], [$changed['name'], $changed['metric_ids'], $changed['time_period'] ?? null]);

        $this->patch($id, ['name' => 'Renamed only']);
        self::assertResponseIsSuccessful();
        self::assertSame([[$rta]], array_column($this->savedGraphs(), 'metric_ids'));
    }

    public function testTheDisplayIsChangedClearedOrKeptWithoutTheMetricsRemoved(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $rta = $this->metricIds['a-ping-rta'];
        $packetLoss = $this->metricIds['a-ping-pl'];
        $display = [
            'interval' => '1d',
            'bar_interval' => '1w',
            'aggregation' => 'avg',
            'type' => 'bar',
            'curve' => 'natural',
            'series' => [
                ['metric_id' => $packetLoss, 'type' => 'line', 'curve' => 'step'],
                ['metric_id' => $rta, 'type' => 'area', 'curve' => 'linear'],
            ],
            'show_thresholds' => true,
        ];
        $id = $this->savedGraphId(['name' => 'Latency', 'metric_ids' => [$packetLoss, $rta]]);

        self::assertSame($display, $this->displayOf($this->patch($id, ['display' => $display])));

        // left out of the patch, the display is kept, without the metric removed
        $changed = $this->patch($id, ['metric_ids' => [$rta]]);
        self::assertResponseIsSuccessful();
        self::assertSame(array_replace($display, ['series' => [$display['series'][1]]]), $this->displayOf($changed));

        $this->patch($id, ['display' => null]);
        self::assertResponseIsSuccessful();
        self::assertSame([null], $this->connection->fetchFirstColumn('SELECT display FROM performance_saved_graph WHERE id = ?', [$id]));
    }

    public function testADisplaySentMayOnlyDrawMetricsOfTheGraph(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $rta = $this->metricIds['a-ping-rta'];
        $packetLoss = $this->metricIds['a-ping-pl'];
        $id = $this->savedGraphId(['name' => 'Latency', 'metric_ids' => [$packetLoss, $rta]]);
        $display = [
            'interval' => 'auto',
            'aggregation' => 'avg',
            'type' => 'template',
            'curve' => 'natural',
            'series' => [['metric_id' => $packetLoss, 'type' => 'bar', 'curve' => 'natural']],
        ];

        $response = $this->patch($id, ['metric_ids' => [$rta], 'display' => $display]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame("[display.series[0].metric_id] This metric is not one of the metrics of the graph.\n", $response['message'] ?? null);

        // a display is sent as a whole
        $this->patch($id, ['display' => ['interval' => '1h']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([null], $this->connection->fetchFirstColumn('SELECT display FROM performance_saved_graph WHERE id = ?', [$id]));
    }

    public function testThePeriodSentReplacesTheOtherKind(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $id = $this->savedGraphId(['name' => 'Latency', 'metric_ids' => [$this->metricIds['a-ping-rta']], 'time_period' => 'last_24_h']);
        $range = ['start' => '2026-12-10T08:00:00+00:00', 'end' => '2026-12-10T20:00:00+00:00'];
        $periodOf = fn (array $graph): array => [$graph['time_period'] ?? null, $this->customPeriodOf($graph)];

        // the range alone replaces the relative period
        self::assertSame([null, $range], $periodOf($this->patch($id, ['custom_period' => $range])));
        self::assertSame([null], $this->connection->fetchFirstColumn('SELECT time_period FROM performance_saved_graph WHERE id = ?', [$id]));

        // a change of name keeps it
        self::assertSame([null, $range], $periodOf($this->patch($id, ['name' => 'Renamed'])));

        // the relative period alone replaces the range
        self::assertSame(['last_7_days', null], $periodOf($this->patch($id, ['time_period' => 'last_7_days'])));
        self::assertSame(
            [[null, null]],
            $this->connection->fetchAllNumeric('SELECT period_start, period_end FROM performance_saved_graph WHERE id = ?', [$id]),
        );

        // both sent, one of them null, as the page does
        self::assertSame([null, $range], $periodOf($this->patch($id, ['time_period' => null, 'custom_period' => $range])));
        self::assertSame(['last_24_h', null], $periodOf($this->patch($id, ['time_period' => 'last_24_h', 'custom_period' => null])));

        // both sent, neither null
        $response = $this->patch($id, ['time_period' => 'last_7_days', 'custom_period' => $range]);
        self::assertResponseStatusCodeSame(422);
        $message = $response['message'] ?? null;
        Assert::string($message);
        self::assertStringStartsWith('[custom_period]', $message);
        self::assertSame(['last_24_h'], $this->connection->fetchFirstColumn('SELECT time_period FROM performance_saved_graph WHERE id = ?', [$id]));
    }

    public function testNobodyElseChangesIt(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $id = $this->savedGraphId(['name' => 'Mine', 'metric_ids' => [$this->metricIds['a-ping-rta']]]);

        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $this->patch($id, ['name' => 'Taken over']);
        self::assertResponseStatusCodeSame(404);

        self::assertSame('Mine', $this->connection->fetchOne('SELECT name FROM performance_saved_graph WHERE id = ?', [$id]));
    }

    public function testItCannotBeGivenAMetricTheOwnerMayNotSee(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $id = $this->savedGraphId(['name' => 'Mine', 'metric_ids' => [$this->metricIds['a-ping-rta']]]);

        $this->patch($id, ['metric_ids' => [$this->metricIds['a-disk-used']]]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testItCannotTakeTheNameOfAnotherGraphOfTheOwner(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $this->savedGraphId(['name' => 'First', 'metric_ids' => [$this->metricIds['a-ping-rta']]]);
        $id = $this->savedGraphId(['name' => 'Second', 'metric_ids' => [$this->metricIds['a-ping-rta']]]);

        $this->patch($id, ['name' => 'First']);
        self::assertResponseStatusCodeSame(409);
    }

    /**
     * @param array<string, mixed> $graph
     */
    private function savedGraphId(array $graph): int
    {
        $id = $this->saveGraph($graph)['id'] ?? null;
        Assert::integer($id);

        return $id;
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private function patch(int $id, array $changes): array
    {
        $response = $this->request('PATCH', self::SAVED_GRAPHS . "/{$id}", [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => $changes,
        ]);

        /** @var array<string, mixed> */
        return $response->toArray(false);
    }
}
