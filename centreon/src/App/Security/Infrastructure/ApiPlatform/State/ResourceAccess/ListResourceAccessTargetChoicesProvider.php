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
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Repository\ResourceAccessTargetRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\ResourceAccessTargetOutput;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use Webmozart\Assert\Assert;

/**
 * The selectors of the form, one per type of target: the operation names its type in {@see self::TARGET_TYPE}.
 *
 * @implements ProviderInterface<ResourceAccessTargetOutput>
 */
final readonly class ListResourceAccessTargetChoicesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    public const TARGET_TYPE = 'resource_access_target_type';

    public function __construct(
        private ResourceAccessTargetRepository $repository,
        private PaginationResolver $paginationResolver,
    ) {
    }

    /**
     * @return iterable<ResourceAccessTargetOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $type = ($operation->getExtraProperties() ?? [])[self::TARGET_TYPE] ?? null;
        Assert::string($type);

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];

        $choices = $this->repository->findChoices(
            ResourceAccessTargetTypeEnum::from($type),
            $this->handleLikeFilter($filters['name'] ?? null, 'name'),
            $this->paginationResolver->resolve($operation, $context),
        );

        $outputs = [];
        foreach ($choices as $choice) {
            $outputs[] = new ResourceAccessTargetOutput($choice->id, $choice->name);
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
