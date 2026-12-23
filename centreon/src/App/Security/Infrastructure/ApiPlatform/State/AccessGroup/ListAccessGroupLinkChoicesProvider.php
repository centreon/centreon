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

namespace App\Security\Infrastructure\ApiPlatform\State\AccessGroup;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Repository\AccessGroupConfigurationRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup\AccessGroupLinkOutput;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use Webmozart\Assert\Assert;

/**
 * The selectors of the form, one per type of link: the operation names its type in {@see self::LINK_TYPE}.
 *
 * @implements ProviderInterface<AccessGroupLinkOutput>
 */
final readonly class ListAccessGroupLinkChoicesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    public const LINK_TYPE = 'access_group_link_type';

    public function __construct(
        private AccessGroupConfigurationRepository $repository,
        private PaginationResolver $paginationResolver,
    ) {
    }

    /**
     * @return iterable<AccessGroupLinkOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $type = ($operation->getExtraProperties() ?? [])[self::LINK_TYPE] ?? null;
        Assert::string($type);

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];

        $choices = $this->repository->findLinkChoices(
            AccessGroupLinkTypeEnum::from($type),
            $this->handleLikeFilter($filters['name'] ?? null, 'name'),
            $this->paginationResolver->resolve($operation, $context),
        );

        $outputs = [];
        foreach ($choices as $choice) {
            $outputs[] = new AccessGroupLinkOutput($choice->id, $choice->name);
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
