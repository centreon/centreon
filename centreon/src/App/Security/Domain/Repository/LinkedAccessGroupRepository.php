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

namespace App\Security\Domain\Repository;

use App\Security\Domain\Aggregate\LinkedAccessGroup;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;

/**
 * The access groups an access (to menus...) can be linked to. The rules of a Cloud platform (Resource Access
 * Management), which share their table, are left out.
 */
interface LinkedAccessGroupRepository
{
    /**
     * The access groups among the ids, by name; an unknown id is left out.
     *
     * @param list<int> $ids
     *
     * @return Collection<LinkedAccessGroup>
     */
    public function findByIds(array $ids): Collection;

    /**
     * By name; those whose name contains the given text, if any.
     *
     * @return \IteratorAggregate<int, LinkedAccessGroup>&\Countable
     */
    public function findChoices(?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable;
}
