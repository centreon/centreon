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

use App\Security\Domain\Aggregate\ResourceAccessTarget;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;

/**
 * What a resource access can list, ordered by name. The image folders of the system, which any user reads, are left out.
 */
interface ResourceAccessTargetRepository
{
    /**
     * Those among the given ids; an unknown id is left out.
     *
     * @param list<int> $ids
     *
     * @return Collection<ResourceAccessTarget>
     */
    public function findByIds(ResourceAccessTargetTypeEnum $type, array $ids): Collection;

    /**
     * @param ?string $name keeps those whose name contains it
     *
     * @return \IteratorAggregate<int, ResourceAccessTarget>&\Countable only the page asked for, if any
     */
    public function findChoices(ResourceAccessTargetTypeEnum $type, ?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable;
}
