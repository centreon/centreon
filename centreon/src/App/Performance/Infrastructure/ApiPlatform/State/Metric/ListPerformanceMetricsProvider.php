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

namespace App\Performance\Infrastructure\ApiPlatform\State\Metric;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Repository\MetricCatalogRepository;
use App\Performance\Infrastructure\ApiPlatform\Resource\Metric\PerformanceMetricResource;
use App\Performance\Infrastructure\ApiPlatform\State\MetricCatalogQuery;

/**
 * Lists the metrics the user may draw, scoped to their resource ACL by the repository. It alone takes exact
 * resource names, as a link to the page sends them.
 *
 * @implements ProviderInterface<PerformanceMetricResource>
 */
final readonly class ListPerformanceMetricsProvider implements ProviderInterface
{
    public function __construct(
        private MetricCatalogRepository $repository,
        private MetricCatalogQuery $query,
    ) {
    }

    /**
     * @return list<PerformanceMetricResource>|TraversablePaginator<PerformanceMetricResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|TraversablePaginator
    {
        $criteria = $this->query->criteria(
            $operation,
            $context,
            ['name' => 'metric', 'host_name' => 'host', 'service_name' => 'service'],
            acceptsResourceNames: true,
        );

        return $this->query->output(
            $this->repository->findMetrics($criteria),
            static fn (GraphMetric $metric): PerformanceMetricResource => new PerformanceMetricResource(
                id: $metric->id,
                name: $metric->name,
                unit: $metric->unit,
                performanceServiceId: $metric->service->id,
                hostId: $metric->service->hostId,
                hostName: $metric->service->hostName,
                serviceId: $metric->service->serviceId,
                serviceName: $metric->service->name,
            ),
        );
    }
}
