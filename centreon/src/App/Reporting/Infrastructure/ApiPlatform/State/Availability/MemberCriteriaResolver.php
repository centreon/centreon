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

use ApiPlatform\Metadata\Operation;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Applies the listing parameters of a member listing: `name[lk]`, `sort[<field>]=asc|desc`, `page` and
 * `itemsPerPage`.
 */
final readonly class MemberCriteriaResolver
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    public function __construct(
        private PaginationResolver $paginationResolver,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @throws BadRequestHttpException
     */
    public function resolve(AvailabilityMemberCriteria $criteria, Operation $operation, array $context): AvailabilityMemberCriteria
    {
        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];

        $name = $this->handleLikeFilter($filters['name'] ?? null, 'name');
        if ($name !== null) {
            $criteria = $criteria->withName($name);
        }

        $criteria = $this->handleSort($filters, $criteria);

        $pagination = $this->paginationResolver->resolve($operation, $context);

        return $pagination instanceof Pagination ? $criteria->withPagination($pagination) : $criteria;
    }
}
