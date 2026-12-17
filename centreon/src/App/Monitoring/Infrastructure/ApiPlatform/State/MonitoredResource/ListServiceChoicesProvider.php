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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\MonitoredResource;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
use App\Monitoring\Domain\Repository\MonitoredResourceRepository;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\MonitoredResource\ServiceChoiceOutput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * The services the comment and downtime forms offer: those the user may see.
 *
 * @implements ProviderInterface<ServiceChoiceOutput>
 */
final readonly class ListServiceChoicesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    /**
     * @param TransformerInterface<MonitoredResource, ServiceChoiceOutput> $transformer
     */
    public function __construct(
        #[Autowire(service: ServiceChoiceTransformer::class)]
        private TransformerInterface $transformer,
        private MonitoredResourceRepository $repository,
        private PaginationResolver $paginationResolver,
        private Security $security,
    ) {
    }

    /**
     * @return iterable<ServiceChoiceOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $criteria = MonitoredResourceCriteria::forActor($credentialUser->credential->actingUser());
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        if (($name = $this->handleLikeFilter($filters['name'] ?? null, 'name')) !== null) {
            $criteria = $criteria->withName($name);
        }

        // An exact id resolves the label of a resource a link names, within what the user may see.
        if (($value = $this->handlePositiveIntFilter($filters['host_id'] ?? null, 'host_id')) !== null) {
            $criteria = $criteria->withHostId($value);
        }

        if (($value = $this->handlePositiveIntFilter($filters['service_id'] ?? null, 'service_id')) !== null) {
            $criteria = $criteria->withServiceId($value);
        }

        $criteria = $this->handleSort($filters, $criteria);

        $services = $this->repository->findServices($criteria);
        $outputs = [];
        foreach ($services as $service) {
            $outputs[] = $this->transformer->transform($service);
        }

        if (! $services instanceof Paginator) {
            return $outputs;
        }

        return new TraversablePaginator(
            new \ArrayIterator($outputs),
            $services->getCurrentPage(),
            $services->getItemsPerPage(),
            $services->getTotalItems(),
        );
    }
}
