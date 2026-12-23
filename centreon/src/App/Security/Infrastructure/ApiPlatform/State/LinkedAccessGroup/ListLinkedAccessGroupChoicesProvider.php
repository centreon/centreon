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

namespace App\Security\Infrastructure\ApiPlatform\State\LinkedAccessGroup;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Security\Domain\Repository\LinkedAccessGroupRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\LinkedAccessGroup\LinkedAccessGroupOutput;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;

/**
 * @implements ProviderInterface<LinkedAccessGroupOutput>
 */
final readonly class ListLinkedAccessGroupChoicesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;

    public function __construct(
        private LinkedAccessGroupRepository $repository,
        private PaginationResolver $paginationResolver,
    ) {
    }

    /**
     * @return iterable<LinkedAccessGroupOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];

        $choices = $this->repository->findChoices(
            $this->handleLikeFilter($filters['name'] ?? null, 'name'),
            $this->paginationResolver->resolve($operation, $context),
        );

        $outputs = [];
        foreach ($choices as $choice) {
            $outputs[] = new LinkedAccessGroupOutput($choice->id, $choice->name);
        }

        if (! $choices instanceof Paginator) {
            return $outputs;
        }

        return new TraversablePaginator(
            new \ArrayIterator($outputs),
            $choices->getCurrentPage(),
            $choices->getItemsPerPage(),
            $choices->getTotalItems(),
        );
    }
}
