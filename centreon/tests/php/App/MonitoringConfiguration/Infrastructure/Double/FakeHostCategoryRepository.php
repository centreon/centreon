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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\LinkedHostCounts;
use App\MonitoringConfiguration\Domain\Repository\Criteria\HostCategoryCriteria;
use App\MonitoringConfiguration\Domain\Repository\HostCategoryRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

final class FakeHostCategoryRepository implements HostCategoryRepository
{
    /** @var array<int, HostCategory> */
    public array $hostCategories = [];

    /** @var array<int, LinkedHostCounts> indexed by category id */
    public array $linkedHostCounts = [];

    /** @var list<string> names of the host severities, which share the table */
    public array $severityNames = [];

    /** @var list<HostCategory> */
    public array $added = [];

    /** @var list<HostCategory> */
    public array $updated = [];

    /** @var array<int, bool> indexed by category id */
    public array $activationUpdates = [];

    public int $nextId = 1;

    public function findNamesByIds(Collection $ids): Collection
    {
        $names = [];
        foreach ($ids as $id) {
            if (isset($this->hostCategories[$id->value])) {
                $names[$id->value] = $this->hostCategories[$id->value]->name;
            }
        }

        return new Collection($names, HostCategoryName::class);
    }

    public function findAll(HostCategoryCriteria $criteria): \IteratorAggregate&\Countable
    {
        return new Collection(array_values($this->hostCategories), HostCategory::class);
    }

    public function findOne(HostCategoryId $id, ActingUser $actor): ?HostCategory
    {
        return $this->hostCategories[$id->value] ?? null;
    }

    public function findLinkedHostCounts(Collection $ids, ActingUser $actor): Collection
    {
        $counts = [];
        foreach ($ids as $id) {
            $counts[$id->value] = $this->linkedHostCounts[$id->value] ?? new LinkedHostCounts();
        }

        return new Collection($counts, LinkedHostCounts::class);
    }

    public function isNameUsed(HostCategoryName $name, ?HostCategoryId $except = null): bool
    {
        $others = array_filter(
            [...array_values($this->hostCategories), ...$this->added],
            static fn (HostCategory $category): bool => $category->id()->value !== $except?->value,
        );
        $names = [
            ...$this->severityNames,
            ...array_map(static fn (HostCategory $category): string => $category->name->value, $others),
        ];

        return in_array(mb_strtolower($name->value), array_map(mb_strtolower(...), $names), true);
    }

    public function add(HostCategory $hostCategory): void
    {
        new \ReflectionProperty(AggregateRoot::class, 'id')->setValue($hostCategory, new HostCategoryId($this->nextId++));
        $this->added[] = $hostCategory;
    }

    public function update(HostCategory $hostCategory): void
    {
        $this->hostCategories[$hostCategory->id()->value] = $hostCategory;
        $this->updated[] = $hostCategory;
    }

    public function updateActivationStatus(HostCategoryId $id, bool $isActivated): void
    {
        $this->hostCategories[$id->value] = $this->hostCategories[$id->value]->with(isActivated: $isActivated);
        $this->activationUpdates[$id->value] = $isActivated;
    }
}
