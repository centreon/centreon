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

namespace App\Performance\Infrastructure\ApiPlatform\State\Service;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Performance\Domain\Model\GraphService;
use App\Performance\Domain\Repository\MetricCatalogRepository;
use App\Performance\Infrastructure\ApiPlatform\Resource\Service\PerformanceServiceResource;
use App\Performance\Infrastructure\ApiPlatform\State\MetricCatalogQuery;

/**
 * Lists the host and service pairs of the graph picker, scoped to the user's resource ACL by the repository.
 *
 * @implements ProviderInterface<PerformanceServiceResource>
 */
final readonly class ListPerformanceServicesProvider implements ProviderInterface
{
    public function __construct(
        private MetricCatalogRepository $repository,
        private MetricCatalogQuery $query,
    ) {
    }

    /**
     * @return list<PerformanceServiceResource>|TraversablePaginator<PerformanceServiceResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|TraversablePaginator
    {
        $criteria = $this->query->criteria($operation, $context, ['name' => 'service', 'host_name' => 'host']);

        return $this->query->output(
            $this->repository->findServices($criteria),
            static fn (GraphService $service): PerformanceServiceResource => new PerformanceServiceResource(
                id: $service->id,
                name: $service->name,
                hostId: $service->hostId,
                hostName: $service->hostName,
                serviceId: $service->serviceId,
            ),
        );
    }
}
