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

namespace App\Security\Domain\Repository\Criteria;

use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * Menu Accesses are global objects: a listing is never scoped to the user.
 */
final class MenuAccessCriteria implements PaginableCriteria, SortableCriteria
{
    use PaginableCriteriaTrait;
    use SortableCriteriaTrait;

    private ?string $search = null;

    private ?bool $isActivated = null;

    /**
     * Matches the menu accesses whose name or alias contains the given text.
     */
    public function withSearch(string $search): self
    {
        // notEmpty() relies on empty(), which would wrongly reject a legitimate search of "0"
        Assert::stringNotEmpty($search);

        $new = clone $this;
        $new->search = $search;

        return $new;
    }

    public function getSearch(): ?string
    {
        return $this->search;
    }

    public function withActivated(bool $isActivated): self
    {
        $new = clone $this;
        $new->isActivated = $isActivated;

        return $new;
    }

    public function getActivated(): ?bool
    {
        return $this->isActivated;
    }

    /**
     * Sortable fields exposed by the API, mapped to their `acl_topology` column.
     *
     * @return array<string, string>
     */
    public function getFieldMapping(): array
    {
        return [
            'name' => 'acl_topo_name',
            'alias' => 'acl_topo_alias',
            'activated' => 'acl_topo_activate',
        ];
    }
}
