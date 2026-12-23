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

namespace App\Security\Infrastructure\ApiPlatform\State\ResourceAccess;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Security\Domain\Repository\Criteria\ResourceAccessCriteria;
use App\Security\Domain\Repository\ResourceAccessConfigurationRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\ResourceAccessListItemOutput;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;

/**
 * Query parameters: `search` (plain text, on the name and the description), `activated`, `sort[name|description|activated]`,
 * `page`, `itemsPerPage`.
 *
 * @implements ProviderInterface<ResourceAccessListItemOutput>
 */
final readonly class ListResourceAccessesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    public function __construct(
        private ResourceAccessConfigurationRepository $repository,
        private ResourceAccessResourceBuilder $resourceBuilder,
        private PaginationResolver $paginationResolver,
    ) {
    }

    /**
     * @return iterable<ResourceAccessListItemOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $criteria = new ResourceAccessCriteria();
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        if (($search = $this->handleSearchFilter($filters['search'] ?? null)) !== null) {
            $criteria = $criteria->withSearch($search);
        }
        if (($isActivated = $this->handleBoolFilter($filters['activated'] ?? null, 'activated')) !== null) {
            $criteria = $criteria->withActivated($isActivated);
        }

        $criteria = $this->handleSort($filters, $criteria);
        if ($criteria->getSort() === []) {
            $criteria = $criteria->withSort('name', SortDirectionEnum::ASC);
        }

        $resourceAccesses = $this->repository->findAll($criteria);
        $items = $this->resourceBuilder->buildList($resourceAccesses);

        if (! $resourceAccesses instanceof Paginator) {
            return $items;
        }

        return new TraversablePaginator(
            $items->getIterator(),
            $resourceAccesses->getCurrentPage(),
            $resourceAccesses->getItemsPerPage(),
            $resourceAccesses->getTotalItems(),
        );
    }
}
