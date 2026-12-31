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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Repository\Criteria\HostCategoryCriteria;
use App\MonitoringConfiguration\Domain\Repository\HostCategoryRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory\HostCategoryCollectionOutput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * @implements ProviderInterface<HostCategoryCollectionOutput>
 */
final readonly class ListHostCategoriesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    /**
     * @param TransformerInterface<HostCategory, HostCategoryCollectionOutput> $transformer
     */
    public function __construct(
        #[Autowire(service: HostCategoryCollectionTransformer::class)]
        private TransformerInterface $transformer,
        private HostCategoryRepository $repository,
        private PaginationResolver $paginationResolver,
        private Security $security,
    ) {
    }

    /**
     * @return iterable<HostCategoryCollectionOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);
        $actor = $credentialUser->credential->actingUser();

        $criteria = HostCategoryCriteria::forActor($actor);
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        if (($search = $this->handleSearchFilter($filters['search'] ?? null)) !== null) {
            $criteria = $criteria->withNameOrAlias($search);
        }

        if (($name = $this->handleLikeFilter($filters['name'] ?? null, 'name')) !== null) {
            $criteria = $criteria->withName($name);
        }

        if (($alias = $this->handleLikeFilter($filters['alias'] ?? null, 'alias')) !== null) {
            $criteria = $criteria->withAlias($alias);
        }

        if (($activated = $this->handleBoolFilter($filters['activated'] ?? null, 'activated')) !== null) {
            $criteria = $criteria->withActivated($activated);
        }

        $criteria = $this->handleSort($filters, $criteria);
        if ($criteria->getSort() === []) {
            $criteria = $criteria->withSort('name', SortDirectionEnum::ASC);
        }

        $hostCategories = $this->repository->findAll($criteria);
        $ids = [];
        foreach ($hostCategories as $hostCategory) {
            $ids[] = $hostCategory->id();
        }
        $counts = $this->repository->findLinkedHostCounts(new Collection($ids, HostCategoryId::class), $actor)->toArray();

        $resources = [];
        foreach ($hostCategories as $hostCategory) {
            $resource = $this->transformer->transform($hostCategory);
            if (($count = $counts[$hostCategory->id()->value] ?? null) !== null) {
                $resource->enabledHostsCount = $count->enabled;
                $resource->disabledHostsCount = $count->disabled;
            }
            $resources[] = $resource;
        }

        if (! $hostCategories instanceof Paginator) {
            return $resources;
        }

        return new TraversablePaginator(
            new \ArrayIterator($resources),
            $hostCategories->getCurrentPage(),
            $hostCategories->getItemsPerPage(),
            $hostCategories->getTotalItems()
        );
    }
}
