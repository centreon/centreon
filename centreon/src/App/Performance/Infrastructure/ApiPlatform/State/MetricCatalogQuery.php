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

namespace App\Performance\Infrastructure\ApiPlatform\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Webmozart\Assert\Assert;

/**
 * Turns the query string of the catalog listings into a criteria scoped to the logged-in user, and a page of
 * results back into what API Platform serializes.
 */
final readonly class MetricCatalogQuery
{
    use IdListFilterTrait;

    public function __construct(
        private Security $security,
        private PaginationResolver $paginationResolver,
    ) {
    }

    /**
     * The criteria of a listing, from its query string; a malformed filter is a 400.
     *
     * @param array<string, mixed> $context
     * @param array<string, 'host'|'service'|'metric'> $nameFilters the "[lk]" filters this listing accepts, and the name each one searches
     * @param bool $acceptsResourceNames whether the listing takes "resource[in][]", see resourceNames()
     */
    public function criteria(
        Operation $operation,
        array $context,
        array $nameFilters,
        bool $acceptsResourceNames = false,
    ): MetricCatalogCriteria {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $criteria = MetricCatalogCriteria::forActor($credentialUser->credential->actingUser());
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];

        foreach ($nameFilters as $filterName => $searched) {
            if (($name = $this->handleLikeFilter($filters[$filterName] ?? null, $filterName)) === null) {
                continue;
            }
            $criteria = match ($searched) {
                'host' => $criteria->withHostName($name),
                'service' => $criteria->withServiceName($name),
                'metric' => $criteria->withMetricName($name),
            };
        }

        if (($ids = $this->handleIdListFilter($filters['id'] ?? null, 'id')) !== []) {
            $criteria = $criteria->withMetricIds($ids);
        }
        if (($ids = $this->handleIdListFilter($filters['host_id'] ?? null, 'host_id')) !== []) {
            $criteria = $criteria->withHostIds($ids);
        }
        if (($ids = $this->handleIdListFilter($filters['performance_service_id'] ?? null, 'performance_service_id')) !== []) {
            $criteria = $criteria->withServiceIds($ids);
        }
        if (($ids = $this->handleIdListFilter($filters['hostgroup_id'] ?? null, 'hostgroup_id')) !== []) {
            $criteria = $criteria->withHostGroupIds($ids);
        }
        if (($ids = $this->handleIdListFilter($filters['servicegroup_id'] ?? null, 'servicegroup_id')) !== []) {
            $criteria = $criteria->withServiceGroupIds($ids);
        }
        if ($acceptsResourceNames && ($names = $this->resourceNames($filters['resource'] ?? null)) !== []) {
            return $criteria->withResourceNames($names);
        }

        return $criteria;
    }

    /**
     * The items found as resources: a page keeps the total of all pages, an unpaginated result is a plain list.
     *
     * @template T of object
     * @template U of object
     *
     * @param \IteratorAggregate<int, T>&\Countable $found
     * @param \Closure(T): U $transform
     *
     * @return list<U>|TraversablePaginator<U>
     */
    public function output(\IteratorAggregate&\Countable $found, \Closure $transform): array|TraversablePaginator
    {
        $outputs = [];
        foreach ($found as $item) {
            $outputs[] = $transform($item);
        }

        if (! $found instanceof Paginator) {
            return $outputs;
        }

        return new TraversablePaginator(
            new \ArrayIterator($outputs),
            $found->getCurrentPage(),
            $found->getItemsPerPage(),
            $found->getTotalItems(),
        );
    }

    /**
     * "resource[in][]=<host>" or "resource[in][]=<host>;<service>": names matched exactly, split on the first ";"
     * as a service name may hold one.
     *
     * @return list<array{string, string|null}> empty when the filter is absent
     */
    private function resourceNames(mixed $value): array
    {
        $values = $this->handleOperatorFilter($value, 'resource', ['in'])['in'] ?? [];
        if (count($values) > MetricCatalogCriteria::MAX_RESOURCE_NAMES) {
            throw new BadRequestHttpException(
                sprintf('The "resource" filter accepts at most %d hosts or services.', MetricCatalogCriteria::MAX_RESOURCE_NAMES)
            );
        }

        $names = [];
        foreach ($values as $resource) {
            $parts = explode(';', $resource, 2);
            $hostName = $parts[0];
            $serviceName = $parts[1] ?? null;
            if ($hostName === '' || $serviceName === '') {
                throw new BadRequestHttpException('The "resource" filter lists "<host>" or "<host>;<service>" names.');
            }
            $names[] = [$hostName, $serviceName];
        }

        return $names;
    }
}
