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

namespace Tests\App\Performance\Infrastructure\Legacy;

use App\Performance\Domain\Exception\MetricSeriesUnavailableException;
use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Model\GraphService;
use App\Performance\Domain\Model\MetricSeries;
use App\Performance\Domain\Model\TimeWindow;
use App\Performance\Infrastructure\Legacy\LegacyRrdMetricSeriesReader;
use App\Performance\Infrastructure\Legacy\MetricChartTransformer;
use App\Performance\Infrastructure\Legacy\RrdGraphSource;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

/**
 * What the reader makes of the output of CentreonGraphNg, faked: metrics without an RRD file are left out,
 * anything else unexpected is a failure that keeps its cause.
 */
final class LegacyRrdMetricSeriesReaderTest extends TestCase
{
    public function testTheMetricsWithAnRrdFileAreDrawn(): void
    {
        $chart = $this->read([
            'global' => ['base' => 1000],
            'times' => [1000, 1300],
            'metrics' => [$this->rawMetric(11, [1.0, 2.0])],
        ]);

        // metric 12 has no RRD file yet: CentreonGraphNg left it out
        self::assertSame([1000, 1300], $chart->times);
        self::assertSame([11], array_map(static fn (MetricSeries $series): int => $series->metric->id, $chart->series));
    }

    public function testMetricsWithoutAnyRrdFileGiveAnEmptyChart(): void
    {
        $chart = $this->read(['global' => ['base' => 1000], 'times' => [], 'metrics' => []]);

        self::assertSame([], $chart->times);
        self::assertSame([], $chart->series);
    }

    public function testNoTimeStepsForMetricsWithAnRrdFileIsAFailure(): void
    {
        $this->expectException(MetricSeriesUnavailableException::class);

        $this->read(['global' => ['base' => 1000], 'times' => [], 'metrics' => [$this->rawMetric(11, [])]]);
    }

    public function testAnythingElseThanAnArrayIsAFailure(): void
    {
        $this->expectException(MetricSeriesUnavailableException::class);

        $this->read(false);
    }

    public function testAFailureOfTheLegacyCodeKeepsItsCause(): void
    {
        $failure = new \RuntimeException('rrdtool is not installed');
        $source = new class ($failure) implements RrdGraphSource {
            public function __construct(private readonly \Throwable $failure)
            {
            }

            public function read(int $userId, array $metricIds, int $start, int $end): mixed
            {
                throw $this->failure;
            }
        };

        try {
            new LegacyRrdMetricSeriesReader($source, new MetricChartTransformer())->read(TestActingUsers::restricted(7), $this->metrics(), $this->window());
            self::fail('The failure is not reported.');
        } catch (MetricSeriesUnavailableException $exception) {
            $cause = $exception->getPrevious();
            self::assertNotNull($cause);
            self::assertSame($failure, $cause->getPrevious());
            self::assertStringContainsString('metrics 11, 12', $cause->getMessage());
        }
    }

    private function read(mixed $output): \App\Performance\Domain\Model\MetricChart
    {
        $source = new class ($output) implements RrdGraphSource {
            public function __construct(private readonly mixed $output)
            {
            }

            public function read(int $userId, array $metricIds, int $start, int $end): mixed
            {
                return $this->output;
            }
        };

        return new LegacyRrdMetricSeriesReader($source, new MetricChartTransformer())->read(TestActingUsers::restricted(7), $this->metrics(), $this->window());
    }

    /**
     * @param list<float> $values
     *
     * @return array<string, mixed>
     */
    private function rawMetric(int $metricId, array $values): array
    {
        return ['metric_id' => $metricId, 'virtual' => 0, 'data' => $values, 'ds_data' => []];
    }

    /**
     * @return non-empty-list<GraphMetric>
     */
    private function metrics(): array
    {
        $service = new GraphService(1, 1, 'web-01', 1, 'Ping');

        return [new GraphMetric(11, 'rta', 'ms', $service), new GraphMetric(12, 'pl', '%', $service)];
    }

    private function window(): TimeWindow
    {
        return new TimeWindow(new \DateTimeImmutable('@1000'), new \DateTimeImmutable('@4600'));
    }
}
