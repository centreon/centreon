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

namespace App\MonitoringConfiguration\Domain\Repository\Criteria;

use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * Graph templates are global objects: a listing is never scoped to the user.
 */
final class GraphTemplateCriteria implements PaginableCriteria, SortableCriteria
{
    use PaginableCriteriaTrait;
    use SortableCriteriaTrait;

    private ?string $name = null;

    private ?string $search = null;

    /**
     * Matches the templates whose name contains the given value.
     */
    public function withName(string $name): self
    {
        // notEmpty() relies on empty(), which would wrongly reject a legitimate name of "0"
        Assert::stringNotEmpty($name);

        $new = clone $this;
        $new->name = $name;

        return $new;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * The search bar's text, matched against the name like {@see withName()}: both apply when both are set.
     */
    public function withSearch(string $search): self
    {
        Assert::stringNotEmpty($search);

        $new = clone $this;
        $new->search = $search;

        return $new;
    }

    public function getSearch(): ?string
    {
        return $this->search;
    }

    /**
     * Sortable fields exposed by the API, mapped to their `giv_graphs_template` column.
     *
     * @return array<string, string>
     */
    public function getFieldMapping(): array
    {
        return [
            'name' => 'name',
            'base' => 'base',
            'is_default' => 'default_tpl1',
        ];
    }
}
