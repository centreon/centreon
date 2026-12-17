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

namespace App\AiConfiguration\Domain\Repository\Criteria;

use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

final class AiProviderCriteria implements SortableCriteria, PaginableCriteria
{
    use SortableCriteriaTrait;
    use PaginableCriteriaTrait;
    public const OPERATOR_EQUAL = 'eq';
    public const OPERATOR_LIKE = 'lk';
    public const ALLOWED_OPERATORS = [self::OPERATOR_EQUAL, self::OPERATOR_LIKE];

    /** @var array<self::OPERATOR_*, list<string>> */
    private array $names = [];

    /** @var list<AiProviderTypeEnum> */
    private array $types = [];

    private ?bool $isActivated = null;

    /**
     * @param self::OPERATOR_* $operator
     */
    public function withName(string $name, string $operator): self
    {
        Assert::notEmpty($name);
        Assert::inArray($operator, self::ALLOWED_OPERATORS);

        $names = $this->names[$operator] ?? [];
        $names[] = $name;
        $names = array_values(array_unique($names));

        $new = clone $this;
        $new->names[$operator] = $names;

        return $new;
    }

    public function withType(string $type): self
    {
        $type = AiProviderTypeEnum::from($type);

        $types = $this->types;
        $types[] = $type;
        $types = array_values(array_unique($types, \SORT_REGULAR));

        $new = clone $this;
        $new->types = $types;

        return $new;
    }

    public function withIsActivated(bool $isActivated): self
    {
        $new = clone $this;
        $new->isActivated = $isActivated;

        return $new;
    }

    /**
     * @return array<self::OPERATOR_*, list<string>>
     */
    public function getNames(): array
    {
        return $this->names;
    }

    /**
     * @return Collection<AiProviderTypeEnum>
     */
    public function getTypes(): Collection
    {
        return new Collection($this->types, AiProviderTypeEnum::class);
    }

    public function getIsActivated(): ?bool
    {
        return $this->isActivated;
    }

    public function getFieldMapping(): array
    {
        return [
            'name' => 'name',
            'type' => 'type',
            'is_activated' => 'is_activated',
        ];
    }
}
