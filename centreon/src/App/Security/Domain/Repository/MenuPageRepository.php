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

use App\Security\Domain\Aggregate\MenuPage;
use App\Shared\Domain\Collection;

interface MenuPageRepository
{
    /**
     * The entries of the menu, a parent always before its children and siblings in the order of the menu. Left out:
     * those of a feature the platform does not have, and whatever is under them.
     *
     * @return Collection<MenuPage>
     */
    public function findAll(): Collection;

    /**
     * The ids among the given ones that are those of a page, left out of the menu or not.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function findExistingIds(array $ids): array;
}
