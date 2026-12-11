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

use App\Performance\Domain\Model\SavedGraph;
use Tests\App\Performance\Infrastructure\ApiPlatform\PerformanceApiTestCase;
use Webmozart\Assert\Assert;

final class CreateSavedGraphProcessorTest extends PerformanceApiTestCase
{
    public function testAGraphIsSavedForTheUserAndListedBackToThemOnly(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $rta = $this->metricIds['a-ping-rta'];
        $packetLoss = $this->metricIds['a-ping-pl'];

        $created = $this->saveGraph(['name' => '  Latency  ', 'metric_ids' => [$packetLoss, $rta], 'time_period' => 'last_24_h']);
        self::assertResponseStatusCodeSame(201);
        $id = $created['id'] ?? null;
        Assert::integer($id);
        self::assertSame('Latency', $created['name'], 'the name is trimmed');
        self::assertSame([$packetLoss, $rta], $created['metric_ids'], 'the drawing order is kept');
        self::assertSame('last_24_h', $created['time_period']);

        self::assertSame([$id], array_column($this->savedGraphs(), 'id'));
        $this->request('GET', self::SAVED_GRAPHS . "/{$id}");
        self::assertResponseIsSuccessful();

        // same rights, another user
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        self::assertSame([], $this->savedGraphs());
        $this->request('GET', self::SAVED_GRAPHS . "/{$id}");
        self::assertResponseStatusCodeSame(404);
    }

    public function testAGraphKeepsHowItIsDrawn(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $rta = $this->metricIds['a-ping-rta'];
        $packetLoss = $this->metricIds['a-ping-pl'];
        $display = [
            'interval' => '1h',
            'bar_interval' => '1d',
            'aggregation' => 'max',
            'type' => 'template',
            'curve' => 'step',
            'series' => [['metric_id' => $rta, 'type' => 'stacked-bar', 'curve' => 'linear']],
            'show_thresholds' => true,
        ];

        $created = $this->saveGraph(['name' => 'Latency', 'metric_ids' => [$packetLoss, $rta], 'display' => $display]);
        self::assertSame($display, $this->displayOf($created));

        $id = $created['id'] ?? null;
        Assert::integer($id);
        self::assertSame($display, $this->displayOf($this->request('GET', self::SAVED_GRAPHS . "/{$id}")->toArray()));

        // a graph saved without display is drawn the default way
        $plain = $this->saveGraph(['name' => 'Plain', 'metric_ids' => [$rta]]);
        self::assertArrayNotHasKey('display', $plain);
    }

    public function testBarsGetAnIntervalFitForThePeriodAndThresholdsAreHiddenUnlessSaid(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $display = ['interval' => '1h', 'aggregation' => 'max', 'type' => 'bar', 'curve' => 'natural', 'series' => []];

        // sent by a client that knows nothing of it
        $created = $this->saveGraph(['name' => 'Latency', 'metric_ids' => [$this->metricIds['a-ping-rta']], 'display' => $display]);

        self::assertSame(['interval' => '1h', 'bar_interval' => 'auto'] + $display + ['show_thresholds' => false], $this->displayOf($created));
        $id = $created['id'] ?? null;
        Assert::integer($id);
        $stored = $this->connection->fetchOne('SELECT display FROM performance_saved_graph WHERE id = ?', [$id]);
        Assert::string($stored);
        $decoded = json_decode($stored, true, 4, JSON_THROW_ON_ERROR);
        Assert::isArray($decoded);
        self::assertSame('auto', $decoded['bar_interval'] ?? null);
        self::assertFalse($decoded['show_thresholds'] ?? null);
    }

    public function testADisplayStoredBeforeBarIntervalsAndThresholdsWereKeptStillOpens(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $id = $this->saveGraph(['name' => 'Latency', 'metric_ids' => [$this->metricIds['a-ping-rta']]])['id'] ?? null;
        Assert::integer($id);
        $this->connection->update(
            'performance_saved_graph',
            ['display' => '{"interval":"1d","aggregation":"min","type":"area","curve":"linear","series":[]}'],
            ['id' => $id],
        );

        $graph = $this->request('GET', self::SAVED_GRAPHS . "/{$id}")->toArray();

        self::assertSame(
            ['interval' => '1d', 'bar_interval' => 'auto', 'aggregation' => 'min', 'type' => 'area', 'curve' => 'linear', 'series' => [], 'show_thresholds' => false],
            $this->displayOf($graph),
        );
    }

    public function testAGraphKeepsTheRangeOfDatesItWasSavedOn(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $range = ['start' => '2026-12-10T08:00:00.000Z', 'end' => '2026-12-10T20:30:00+01:00'];

        $created = $this->saveGraph([
            'name' => 'Zoomed',
            'metric_ids' => [$this->metricIds['a-ping-rta']],
            'time_period' => null,
            'custom_period' => $range,
        ]);
        $expected = ['start' => '2026-12-10T08:00:00+00:00', 'end' => '2026-12-10T19:30:00+00:00'];
        self::assertSame($expected, $this->customPeriodOf($created));
        self::assertArrayNotHasKey('time_period', $created);

        $id = $created['id'] ?? null;
        Assert::integer($id);
        $graph = $this->request('GET', self::SAVED_GRAPHS . "/{$id}")->toArray();
        self::assertSame($expected, $this->customPeriodOf($graph));

        // a relative period has none
        $relative = $this->saveGraph(['name' => 'Relative', 'metric_ids' => [$this->metricIds['a-ping-rta']], 'time_period' => 'last_24_h']);
        self::assertArrayNotHasKey('custom_period', $relative);
    }

    public function testAStoredRangeThatCannotBeShownIsDroppedAndTheGraphStillOpens(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $id = $this->saveGraph(['name' => 'Latency', 'metric_ids' => [$this->metricIds['a-ping-rta']]])['id'] ?? null;
        Assert::integer($id);
        $this->connection->update('performance_saved_graph', ['period_start' => 2000, 'period_end' => 1000], ['id' => $id]);

        $graph = $this->request('GET', self::SAVED_GRAPHS . "/{$id}")->toArray();

        self::assertResponseIsSuccessful();
        self::assertArrayNotHasKey('custom_period', $graph);
    }

    public function testAStoredDisplayThatCannotBeReadIsDroppedAndTheGraphStillOpens(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $id = $this->saveGraph(['name' => 'Latency', 'metric_ids' => [$this->metricIds['a-ping-rta']]])['id'] ?? null;
        Assert::integer($id);
        $this->connection->update('performance_saved_graph', ['display' => '{"interval":"3h"}'], ['id' => $id]);

        $graph = $this->request('GET', self::SAVED_GRAPHS . "/{$id}")->toArray();

        self::assertResponseIsSuccessful();
        self::assertNull($this->displayOf($graph));
    }

    public function testAUserKeepsABoundedNumberOfGraphs(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $graph = ['metric_ids' => [$this->metricIds['a-ping-rta']]];
        $id = $this->saveGraph(['name' => 'Graph 1'] + $graph)['id'] ?? null;
        Assert::integer($id);
        $ownerId = $this->connection->fetchOne('SELECT contact_id FROM performance_saved_graph WHERE id = ?', [$id]);
        Assert::numeric($ownerId);
        for ($index = 2; $index <= SavedGraph::MAX_PER_OWNER; $index++) {
            $this->connection->insert('performance_saved_graph', [
                'contact_id' => (int) $ownerId,
                'name' => "Graph {$index}",
                'metric_ids' => "[{$this->metricIds['a-ping-rta']}]",
                'created_at' => 1796900000,
                'updated_at' => 1796900000,
            ]);
        }

        $response = $this->saveGraph(['name' => 'One too many'] + $graph, false);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('You cannot keep more than 200 saved graphs: delete one first.', $response['message'] ?? null);
        self::assertCount(SavedGraph::MAX_PER_OWNER, $this->savedGraphs());
    }

    public function testAGraphThatCannotBeReadIsLeftOutAndCanStillBeDeleted(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $graph = ['metric_ids' => [$this->metricIds['a-ping-rta']]];
        $broken = $this->saveGraph(['name' => 'Broken'] + $graph)['id'] ?? null;
        Assert::integer($broken);
        $kept = $this->saveGraph(['name' => 'Kept'] + $graph)['id'] ?? null;
        Assert::integer($kept);
        $this->connection->update('performance_saved_graph', ['metric_ids' => 'not json'], ['id' => $broken]);

        self::assertSame([$kept], array_column($this->savedGraphs(), 'id'));
        $this->request('GET', self::SAVED_GRAPHS . "/{$broken}");
        self::assertResponseStatusCodeSame(404);

        $this->request('DELETE', self::SAVED_GRAPHS . "/{$broken}");
        self::assertResponseStatusCodeSame(204);
        self::assertEquals(0, $this->connection->fetchOne('SELECT COUNT(*) FROM performance_saved_graph WHERE id = ?', [$broken]));
    }

    public function testAGraphHoldsOnlyMetricsTheUserMaySee(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $disk = $this->metricIds['a-disk-used'];

        $response = $this->saveGraph(['name' => 'Disk', 'metric_ids' => [$this->metricIds['a-ping-rta'], $disk]], false);
        self::assertResponseStatusCodeSame(422);
        self::assertSame("[metric_ids] Metrics not found: {$disk}.\n", $response['message'] ?? null);
    }

    public function testNamesAreUniquePerUserWhateverTheCase(): void
    {
        $graph = ['metric_ids' => [$this->metricIds['a-ping-rta']]];
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        $this->saveGraph(['name' => 'Twice'] + $graph);
        self::assertResponseStatusCodeSame(201);
        $this->saveGraph(['name' => 'twice'] + $graph, false);
        self::assertResponseStatusCodeSame(409);

        // the name is free for another user
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $this->saveGraph(['name' => 'Twice'] + $graph);
        self::assertResponseStatusCodeSame(201);
    }

    public function testSavingRequiresTheGraphsMenuRight(): void
    {
        $this->loginAsUser(withGraphsMenu: false, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        $this->request('GET', self::SAVED_GRAPHS);
        self::assertResponseStatusCodeSame(403);
        $this->saveGraph(['name' => 'No', 'metric_ids' => [$this->metricIds['a-ping-rta']]], false);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnonymousCallsAreRejected(): void
    {
        $this->saveGraph(['name' => 'No', 'metric_ids' => [$this->metricIds['a-ping-rta']]], false);
        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @param array<string, mixed> $graph
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidGraphs')]
    public function testAnInvalidGraphIsRejected(array $graph, string $propertyPath): void
    {
        $this->login();

        $response = $this->saveGraph($graph + ['name' => 'Valid', 'metric_ids' => [$this->metricIds['a-ping-rta']]], false);
        self::assertResponseStatusCodeSame(422);
        $message = $response['message'] ?? null;
        Assert::string($message);
        self::assertStringStartsWith("[{$propertyPath}", $message);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidGraphs(): iterable
    {
        yield 'blank name' => [['name' => '   '], 'name'];

        yield 'name too long' => [['name' => str_repeat('a', 256)], 'name'];

        yield 'no metric' => [['metric_ids' => []], 'metric_ids'];

        yield 'too many metrics' => [['metric_ids' => range(1, 301)], 'metric_ids'];

        yield 'duplicated metric' => [['metric_ids' => [1, 1]], 'metric_ids'];

        yield 'negative metric' => [['metric_ids' => [-1]], 'metric_ids'];

        yield 'unknown period' => [['time_period' => 'last week; drop'], 'time_period'];

        yield 'metric id as a string' => [['metric_ids' => ['1']], 'metric_ids'];

        yield 'metric id as a float' => [['metric_ids' => [1.5]], 'metric_ids'];

        yield 'metric ids as a string' => [['metric_ids' => '1,2'], 'metric_ids'];

        yield 'metric ids with keys' => [['metric_ids' => ['a' => 1]], 'metric_ids'];

        $range = ['start' => '2026-12-10T08:00:00Z', 'end' => '2026-12-10T20:00:00Z'];

        yield 'a relative period and a range' => [['time_period' => 'last_24_h', 'custom_period' => $range], 'custom_period'];

        yield 'a range ending before it starts' => [['custom_period' => ['end' => '2026-12-10T07:00:00Z'] + $range], 'custom_period.end'];

        yield 'a range too long' => [['custom_period' => ['start' => '2024-01-01T00:00:00Z'] + $range], 'custom_period.end'];

        yield 'a range before 1970' => [['custom_period' => ['start' => '1969-12-31T00:00:00Z'] + $range], 'custom_period.end'];

        yield 'a range start that is not a date' => [['custom_period' => ['start' => 'yesterday'] + $range], 'custom_period.start'];

        yield 'a range start that does not exist' => [['custom_period' => ['start' => '2026-13-40T00:00:00Z'] + $range], 'custom_period.start'];

        yield 'a range without its end' => [['custom_period' => array_diff_key($range, ['end' => true])], 'custom_period.end'];

        yield 'a range end as a number' => [['custom_period' => ['end' => 1796985002] + $range], 'custom_period'];

        yield 'a range as a string' => [['custom_period' => '2026-12-10T08:00:00Z/2026-12-10T20:00:00Z'], 'custom_period'];

        $display = ['interval' => 'auto', 'aggregation' => 'avg', 'type' => 'line', 'curve' => 'natural', 'series' => []];
        $bar = ['metric_id' => 1, 'type' => 'bar', 'curve' => 'natural'];

        yield 'display without its interval' => [['display' => array_diff_key($display, ['interval' => true])], 'display'];

        yield 'unknown interval' => [['display' => ['interval' => '2h'] + $display], 'display'];

        yield 'unknown aggregation' => [['display' => ['aggregation' => 'sum'] + $display], 'display'];

        yield 'unknown type' => [['display' => ['type' => 'pie'] + $display], 'display'];

        yield 'unknown curve' => [['display' => ['curve' => 'bezier'] + $display], 'display'];

        yield 'interval as a number' => [['display' => ['interval' => 5] + $display], 'display'];

        yield 'unknown bar interval' => [['display' => ['bar_interval' => '2h'] + $display], 'display'];

        yield 'bar interval as a number' => [['display' => ['bar_interval' => 5] + $display], 'display'];

        yield 'bar interval as a list' => [['display' => ['bar_interval' => ['1h']] + $display], 'display'];

        yield 'show thresholds as a string' => [['display' => ['show_thresholds' => 'yes'] + $display], 'display'];

        yield 'show thresholds as a number' => [['display' => ['show_thresholds' => 1] + $display], 'display'];

        yield 'series not a list' => [['display' => ['series' => 'bar'] + $display], 'display'];

        yield 'a series of a metric the graph does not draw' => [['display' => ['series' => [$bar]] + $display], 'display'];

        yield 'a series following the curve template' => [['display' => ['series' => [['type' => 'template'] + $bar]] + $display], 'display'];

        yield 'a series without its curve' => [['display' => ['series' => [array_diff_key($bar, ['curve' => true])]] + $display], 'display'];

        yield 'a series metric id as a string' => [['display' => ['series' => [['metric_id' => '1'] + $bar]] + $display], 'display'];

        yield 'a metric drawn two ways' => [['display' => ['series' => [$bar, ['type' => 'area'] + $bar]] + $display], 'display'];

        yield 'too many series' => [['display' => ['series' => array_map(static fn (int $id): array => ['metric_id' => $id] + $bar, range(1, 301))] + $display], 'display'];
    }
}
