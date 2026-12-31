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

namespace App\MonitoringConfiguration\Domain\Repository;

use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\LinkedHostCounts;
use App\MonitoringConfiguration\Domain\Repository\Criteria\HostCategoryCriteria;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

interface HostCategoryRepository
{
    /**
     * @return \IteratorAggregate<int, HostCategory>&\Countable
     */
    public function findAll(HostCategoryCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * Never returns a severity, though both share the `hostcategories` table.
     *
     * @param Collection<HostCategoryId> $ids
     *
     * @return Collection<HostCategoryName> indexed by id
     */
    public function findNamesByIds(Collection $ids): Collection;

    /**
     * With its hosts and host templates. Null when the category does not exist, is a severity, or is out of the
     * actor's scope.
     */
    public function findOne(HostCategoryId $id, ActingUser $actor): ?HostCategory;

    /**
     * Counts only the hosts the actor can see.
     *
     * @param Collection<HostCategoryId> $ids
     *
     * @return Collection<LinkedHostCounts> indexed by category id, one entry per requested id
     */
    public function findLinkedHostCounts(Collection $ids, ActingUser $actor): Collection;

    /**
     * Whether a host category or a host severity has this name, case-insensitively: both share the `hostcategories`
     * table. The category $except is left out, so that it can keep its own name.
     */
    public function isNameUsed(HostCategoryName $name, ?HostCategoryId $except = null): bool;

    /**
     * Stores the category with its links to hosts and host templates, and assigns its id.
     */
    public function add(HostCategory $hostCategory): void;

    /**
     * Stores its row and replaces its links to hosts and host templates.
     */
    public function update(HostCategory $hostCategory): void;

    public function updateActivationStatus(HostCategoryId $id, bool $isActivated): void;
}
