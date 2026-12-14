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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceTemplate;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceTemplatePairChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceTemplatePairChoiceRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceTemplate\ServiceTemplatePairChoicesOutput;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Not ACL-scoped: the page permission alone gates access. Query parameters: `search` (plain text, keeps the pairs
 * whose host template name or service template name contains it), `page`, `itemsPerPage`.
 *
 * @implements ProviderInterface<ServiceTemplatePairChoicesOutput>
 */
final readonly class ListServiceTemplatePairsChoicesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;

    /**
     * @param TransformerInterface<ServiceTemplatePairChoice, ServiceTemplatePairChoicesOutput> $transformer
     */
    public function __construct(
        #[Autowire(service: ServiceTemplatePairChoicesOutputTransformer::class)]
        private TransformerInterface $transformer,
        private ServiceTemplatePairChoiceRepository $repository,
        private PaginationResolver $paginationResolver,
    ) {
    }

    /**
     * @return iterable<ServiceTemplatePairChoicesOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $criteria = ServiceTemplatePairChoiceCriteria::unscoped();
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array{search?: mixed} $filters */
        $filters = $context['filters'] ?? [];
        if (($search = $this->handleSearchFilter($filters['search'] ?? null)) !== null) {
            $criteria = $criteria->withHostTemplateOrServiceTemplateName($search);
        }

        $choices = $this->repository->findAll($criteria);
        $outputs = new Collection(
            array_map($this->transformer->transform(...), iterator_to_array($choices, false)),
            ServiceTemplatePairChoicesOutput::class,
        );
        if (! $choices instanceof Paginator) {
            return $outputs;
        }

        return new TraversablePaginator(
            $outputs->getIterator(),
            $choices->getCurrentPage(),
            $choices->getItemsPerPage(),
            $choices->getTotalItems()
        );
    }
}
