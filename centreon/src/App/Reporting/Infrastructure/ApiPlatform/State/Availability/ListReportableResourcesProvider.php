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

namespace App\Reporting\Infrastructure\ApiPlatform\State\Availability;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Reporting\Domain\Model\Resource\ReportedHost;
use App\Reporting\Domain\Model\Resource\ReportedHostGroup;
use App\Reporting\Domain\Model\Resource\ReportedServiceGroup;
use App\Reporting\Domain\Repository\Criteria\ReportedResourceCriteria;
use App\Reporting\Domain\Repository\ReportedResourceRepository;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\ResourceReferenceOutput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * The hosts, host groups or service groups the user may report on, by name, as the path names them.
 *
 * @implements ProviderInterface<ResourceReferenceOutput>
 */
final readonly class ListReportableResourcesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use MemberPageTrait;

    public function __construct(
        private ReportedResourceRepository $repository,
        private PaginationResolver $paginationResolver,
        private Security $security,
    ) {
    }

    /**
     * @return list<ResourceReferenceOutput>|TraversablePaginator<ResourceReferenceOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|TraversablePaginator
    {
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        $criteria = ReportedResourceCriteria::forActor($user->credential->actingUser());
        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        $name = $this->handleLikeFilter($filters['name'] ?? null, 'name');
        if ($name !== null) {
            $criteria = $criteria->withName($name);
        }
        $pagination = $this->paginationResolver->resolve($operation, $context);
        if ($pagination instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        $toOutput = static fn (ReportedHost|ReportedHostGroup|ReportedServiceGroup $resource): ResourceReferenceOutput => new ResourceReferenceOutput(
            $resource->id->value,
            $resource->name,
        );
        $path = $operation instanceof HttpOperation ? (string) $operation->getUriTemplate() : '';

        return match (true) {
            str_ends_with($path, '/host_groups') => $this->pageOf($this->repository->findHostGroups($criteria), $toOutput),
            str_ends_with($path, '/service_groups') => $this->pageOf($this->repository->findServiceGroups($criteria), $toOutput),
            default => $this->pageOf($this->repository->findHosts($criteria), $toOutput),
        };
    }
}
