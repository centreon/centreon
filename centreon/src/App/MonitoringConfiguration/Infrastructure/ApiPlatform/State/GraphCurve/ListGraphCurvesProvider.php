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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Domain\Repository\Criteria\GraphCurveCriteria;
use App\MonitoringConfiguration\Domain\Repository\GraphCurveRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveResource;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;

/**
 * Query parameters: `search` (plain text, on the name or the metric name), `name[lk]`, `metric_name[lk]`,
 * `sort[name|metric_name|order|is_default]`, `page`, `itemsPerPage`.
 *
 * @implements ProviderInterface<GraphCurveResource>
 */
final readonly class ListGraphCurvesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    public function __construct(
        private GraphCurveRepository $repository,
        private GraphCurveResourceBuilder $resourceBuilder,
        private PaginationResolver $paginationResolver,
    ) {
    }

    /**
     * @return iterable<GraphCurveResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $criteria = new GraphCurveCriteria();
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        if (($search = $this->handleSearchFilter($filters['search'] ?? null)) !== null) {
            $criteria = $criteria->withNameOrMetricName($search);
        }

        if (($name = $this->handleLikeFilter($filters['name'] ?? null, 'name')) !== null) {
            $criteria = $criteria->withName($name);
        }

        if (($metricName = $this->handleLikeFilter($filters['metric_name'] ?? null, 'metric_name')) !== null) {
            $criteria = $criteria->withMetricName($metricName);
        }

        $criteria = $this->handleSort($filters, $criteria);
        if ($criteria->getSort() === []) {
            $criteria = $criteria->withSort('name', SortDirectionEnum::ASC);
        }

        $curves = $this->repository->findAll($criteria);
        $resources = $this->resourceBuilder->buildAll($curves);

        if (! $curves instanceof Paginator) {
            return $resources;
        }

        return new TraversablePaginator(
            new \ArrayIterator($resources),
            $curves->getCurrentPage(),
            $curves->getItemsPerPage(),
            $curves->getTotalItems(),
        );
    }
}
