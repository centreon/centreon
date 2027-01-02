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

namespace Tests\Core\Dashboard\Infrastructure\Repository;

use Adaptation\Database\Connection\Model\ConnectionConfig;
use Centreon\Domain\RequestParameters\RequestParameters;
use Centreon\Infrastructure\DatabaseConnection;
use Core\Dashboard\Domain\Model\Metric\PerformanceMetric;
use Core\Dashboard\Domain\Model\Metric\ResourceMetric;
use Core\Dashboard\Infrastructure\Repository\DbReadDashboardPerformanceMetricRepository;
use PHPUnit\Framework\TestCase;

final class DbReadDashboardPerformanceMetricRepositoryTest extends TestCase
{
    public function testItKeepsTheMetricsOfAServiceSharedByTwoHostsApart(): void
    {
        $repository = $this->createRepository([
            $this->createRow(metricId: 1, metricName: 'rta', hostId: 10, hostName: 'web-01'),
            $this->createRow(metricId: 2, metricName: 'rta', hostId: 11, hostName: 'web-02'),
            $this->createRow(metricId: 3, metricName: 'pl', hostId: 10, hostName: 'web-01'),
            $this->createRow(metricId: 4, metricName: 'pl', hostId: 11, hostName: 'web-02'),
        ]);

        $resources = array_map(
            static fn (ResourceMetric $resource): array => [
                $resource->getServiceId(),
                $resource->getParentId(),
                $resource->getParentName(),
                array_map(static fn (PerformanceMetric $metric): int => $metric->getId(), $resource->getMetrics()),
            ],
            $repository->findByRequestParameters(new RequestParameters())
        );

        self::assertSame([[5, 10, 'web-01', [1, 3]], [5, 11, 'web-02', [2, 4]]], $resources);
    }

    /**
     * @param list<array<string, int|float|string|null>> $rows
     */
    private function createRepository(array $rows): DbReadDashboardPerformanceMetricRepository
    {
        $metrics = $this->createStub(\PDOStatement::class);
        $metrics->method('fetchAll')->willReturn($rows);
        $total = $this->createStub(\PDOStatement::class);
        $total->method('fetchColumn')->willReturn(count($rows));

        $database = $this->createStub(DatabaseConnection::class);
        $database->method('getConnectionConfig')->willReturn(
            new ConnectionConfig('localhost', 'user', 'password', 'centreon', 'centreon_storage')
        );
        $database->method('prepare')->willReturn($metrics);
        $database->method('query')->willReturn($total);

        return new DbReadDashboardPerformanceMetricRepository($database);
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function createRow(int $metricId, string $metricName, int $hostId, string $hostName): array
    {
        return [
            'metric_id' => $metricId,
            'metric_name' => $metricName,
            'unit_name' => 'ms',
            'warn' => null,
            'crit' => null,
            'warn_low' => null,
            'crit_low' => null,
            'current_value' => 1.0,
            'min' => null,
            'max' => null,
            'parent_name' => $hostName,
            'name' => 'Ping',
            'service_id' => 5,
            'parent_id' => $hostId,
        ];
    }
}
