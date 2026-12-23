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

use App\Security\Domain\Aggregate\LinkedAccessGroup;
use App\Security\Domain\Repository\LinkedAccessGroupRepository;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;

/**
 * Knows the access groups whose id is in the list only.
 */
final readonly class FakeLinkedAccessGroupRepository implements LinkedAccessGroupRepository
{
    /**
     * @param list<int> $knownIds
     */
    public function __construct(
        private array $knownIds,
    ) {
    }

    public function findByIds(array $ids): Collection
    {
        return new Collection(
            array_map(
                static fn (int $id): LinkedAccessGroup => new LinkedAccessGroup($id, "group {$id}"),
                array_values(array_intersect($ids, $this->knownIds)),
            ),
            LinkedAccessGroup::class,
        );
    }

    public function findChoices(?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable
    {
        return $this->findByIds($this->knownIds);
    }
}
