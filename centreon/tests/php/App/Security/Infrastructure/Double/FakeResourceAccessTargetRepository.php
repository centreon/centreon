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

namespace Tests\App\Security\Infrastructure\Double;

use App\Security\Domain\Aggregate\ResourceAccessTarget;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Repository\ResourceAccessTargetRepository;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;

/**
 * Knows the targets whose id is in the list only, whatever their type.
 */
final readonly class FakeResourceAccessTargetRepository implements ResourceAccessTargetRepository
{
    /**
     * @param list<int> $knownIds
     */
    public function __construct(
        private array $knownIds,
    ) {
    }

    public function findByIds(ResourceAccessTargetTypeEnum $type, array $ids): Collection
    {
        return new Collection(
            array_map(
                static fn (int $id): ResourceAccessTarget => new ResourceAccessTarget($id, "{$type->value} {$id}"),
                array_values(array_intersect($ids, $this->knownIds)),
            ),
            ResourceAccessTarget::class,
        );
    }

    public function findChoices(ResourceAccessTargetTypeEnum $type, ?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable
    {
        return $this->findByIds($type, $this->knownIds);
    }
}
