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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaCriteria;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\MediaImageOutput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * @implements ProviderInterface<MediaImageOutput>
 */
final readonly class ListMediaImagesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    public function __construct(
        private MediaRepository $repository,
        private MediaImageOutputBuilder $builder,
        private PaginationResolver $paginationResolver,
        private Security $security,
    ) {
    }

    /**
     * @return iterable<MediaImageOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $criteria = MediaCriteria::forActor($credentialUser->credential->actingUser())->inUserFoldersOnly()->forImageManagement();
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        if (($search = $this->handleSearchFilter($filters['search'] ?? null)) !== null) {
            $criteria = $criteria->withSearch($search);
        }

        if (($folderId = $this->handlePositiveIntFilter($filters['folder_id'] ?? null, 'folder_id')) !== null) {
            $criteria = $criteria->withFolder(new MediaDirectoryId($folderId));
        }

        $criteria = $this->handleSort($filters, $criteria);
        if ($criteria->getSort() === []) {
            // grouped by folder on the page
            $criteria = $criteria->withSort('folder', SortDirectionEnum::ASC)->withSort('name', SortDirectionEnum::ASC);
        }

        $medias = $this->repository->findAll($criteria);
        $outputs = $this->builder->build($medias);

        if (! $medias instanceof Paginator) {
            return $outputs;
        }

        return new TraversablePaginator(
            new \ArrayIterator($outputs),
            $medias->getCurrentPage(),
            $medias->getItemsPerPage(),
            $medias->getTotalItems(),
        );
    }
}
