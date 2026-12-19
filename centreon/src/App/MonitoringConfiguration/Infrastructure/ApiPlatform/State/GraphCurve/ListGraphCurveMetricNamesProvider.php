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
use App\MonitoringConfiguration\Domain\Aggregate\MetricName\MetricName;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MetricNameCriteria;
use App\MonitoringConfiguration\Domain\Repository\MetricNameRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveMetricNameOutput;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Suggestions for the metric name of a curve, which stays free text. Query parameters: `search` (plain text, keeps
 * the names that contain it), `page`, `itemsPerPage`. The names are not counted, which would scan the metrics a
 * second time: `totalItems` only covers the pages up to this one, plus one name when another page follows, so that
 * the next page is still linked.
 *
 * @implements ProviderInterface<GraphCurveMetricNameOutput>
 */
final readonly class ListGraphCurveMetricNamesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;

    /**
     * @param TransformerInterface<MetricName, GraphCurveMetricNameOutput> $transformer
     */
    public function __construct(
        #[Autowire(service: GraphCurveMetricNameOutputTransformer::class)]
        private TransformerInterface $transformer,
        private MetricNameRepository $repository,
        private PaginationResolver $paginationResolver,
    ) {
    }

    /**
     * @return iterable<GraphCurveMetricNameOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $criteria = new MetricNameCriteria();
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array{search?: mixed} $filters */
        $filters = $context['filters'] ?? [];
        if (($search = $this->handleSearchFilter($filters['search'] ?? null)) !== null) {
            $criteria = $criteria->withSearch($search);
        }

        $outputs = array_values(array_map($this->transformer->transform(...), $this->repository->findAll($criteria)->toArray()));
        if (! $pagination instanceof Pagination) {
            return $outputs;
        }

        $knownItems = $pagination->getOffset() + count($outputs);

        return new TraversablePaginator(
            new \ArrayIterator(array_slice($outputs, 0, $pagination->itemsPerPage)),
            $pagination->page,
            $pagination->itemsPerPage,
            $knownItems,
        );
    }
}
