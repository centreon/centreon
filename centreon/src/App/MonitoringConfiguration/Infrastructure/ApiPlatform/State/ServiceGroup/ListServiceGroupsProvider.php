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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceGroupCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceGroupRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupCollectionOutput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Webmozart\Assert\Assert;

/**
 * @implements ProviderInterface<ServiceGroupCollectionOutput>
 */
final readonly class ListServiceGroupsProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    /**
     * @param TransformerInterface<ServiceGroup, ServiceGroupCollectionOutput> $transformer
     */
    public function __construct(
        #[Autowire(service: ServiceGroupCollectionOutputTransformer::class)]
        private TransformerInterface $transformer,
        private ServiceGroupRepository $repository,
        private PaginationResolver $paginationResolver,
        private Security $security,
    ) {
    }

    /**
     * @return iterable<ServiceGroupCollectionOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $criteria = ServiceGroupCriteria::forActor($credentialUser->credential->actingUser());
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        if (($search = $this->handleSearch($filters['search'] ?? null)) !== null) {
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

        $serviceGroups = $this->repository->findAll($criteria);
        $resources = [];
        foreach ($serviceGroups as $serviceGroup) {
            $resources[] = $this->transformer->transform($serviceGroup);
        }

        if (! $serviceGroups instanceof Paginator) {
            return $resources;
        }

        return new TraversablePaginator(
            new \ArrayIterator($resources),
            $serviceGroups->getCurrentPage(),
            $serviceGroups->getItemsPerPage(),
            $serviceGroups->getTotalItems()
        );
    }

    /**
     * A plain "search=<text>"; an empty one is absent.
     */
    private function handleSearch(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_scalar($value)) {
            throw new BadRequestHttpException('The "search" filter must be plain text: "search=<text>".');
        }

        $search = (string) $value;

        return $search !== '' ? $search : null;
    }
}
