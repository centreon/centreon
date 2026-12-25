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

use App\Security\Domain\Repository\ActorScopedCriteriaTrait;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

final class ServiceGroupCriteria implements PaginableCriteria, SortableCriteria
{
    use PaginableCriteriaTrait;
    use SortableCriteriaTrait;
    use ActorScopedCriteriaTrait;

    private ?string $name = null;

    private ?string $alias = null;

    private ?string $nameOrAlias = null;

    private ?bool $activated = null;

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
     * Matches groups whose alias contains the given value.
     */
    public function withAlias(string $alias): self
    {
        Assert::stringNotEmpty($alias);

        $new = clone $this;
        $new->alias = $alias;

        return $new;
    }

    public function getAlias(): ?string
    {
        return $this->alias;
    }

    /**
     * Matches groups whose name or alias contains the given value.
     */
    public function withNameOrAlias(string $value): self
    {
        Assert::stringNotEmpty($value);

        $new = clone $this;
        $new->nameOrAlias = $value;

        return $new;
    }

    public function getNameOrAlias(): ?string
    {
        return $this->nameOrAlias;
    }

    public function withActivated(bool $activated): self
    {
        $new = clone $this;
        $new->activated = $activated;

        return $new;
    }

    public function getActivated(): ?bool
    {
        return $this->activated;
    }

    /**
     * Sortable fields exposed by the API, mapped to their `servicegroup` table column.
     *
     * @return array<string, string>
     */
    public function getFieldMapping(): array
    {
        return [
            'name' => 'sg_name',
            'activated' => 'sg_activate',
        ];
    }
}
