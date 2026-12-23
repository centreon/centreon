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
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\MenuPage;
use App\Security\Domain\Exception\MenuAccessNotFoundException;
use App\Security\Domain\Repository\Criteria\MenuAccessCriteria;
use App\Security\Domain\Repository\MenuAccessRepository;
use App\Security\Domain\Repository\MenuPageRepository;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;

/**
 * Knows the access groups and the pages whose id is in the list only.
 */
final class FakeMenuAccessRepository implements MenuAccessRepository, MenuPageRepository
{
    /** @var array<int, MenuAccess> */
    public array $menuAccesses = [];

    /** @var list<string> the writes, in order */
    public array $calls = [];

    /**
     * @param list<int> $accessGroupIds
     * @param list<int> $pageIds
     */
    public function __construct(
        private readonly array $accessGroupIds = [],
        private readonly array $pageIds = [],
    ) {
    }

    /**
     * @return Collection<MenuAccess>|Collection<MenuPage>
     */
    public function findAll(?MenuAccessCriteria $criteria = null): Collection
    {
        return $criteria instanceof MenuAccessCriteria
            ? new Collection(array_values($this->menuAccesses), MenuAccess::class)
            : new Collection([], MenuPage::class);
    }

    public function findExistingIds(array $ids): array
    {
        return array_values(array_intersect($ids, $this->pageIds));
    }

    public function getById(MenuAccessId $id): MenuAccess
    {
        return $this->menuAccesses[$id->value] ?? throw new MenuAccessNotFoundException($id->value);
    }

    public function findByIds(Collection $ids): Collection
    {
        $wanted = array_map(static fn (MenuAccessId $id): int => $id->value, $ids->toArray());

        return new Collection(array_values(array_intersect_key($this->menuAccesses, array_flip($wanted))), MenuAccess::class);
    }

    public function isNameUsed(MenuAccessName $name, ?MenuAccessId $excludingId = null): bool
    {
        foreach ($this->menuAccesses as $id => $menuAccess) {
            if ($menuAccess->name->value === $name->value && $id !== $excludingId?->value) {
                return true;
            }
        }

        return false;
    }

    public function findAccessGroups(array $ids): Collection
    {
        return new Collection(
            array_map(
                static fn (int $id): LinkedAccessGroup => new LinkedAccessGroup($id, "group {$id}"),
                array_values(array_intersect($ids, $this->accessGroupIds)),
            ),
            LinkedAccessGroup::class,
        );
    }

    public function findAccessGroupChoices(?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable
    {
        return $this->findAccessGroups($this->accessGroupIds);
    }

    public function add(MenuAccess $menuAccess): void
    {
        $id = $this->menuAccesses === [] ? 1 : max(array_keys($this->menuAccesses)) + 1;
        (new \ReflectionProperty(AggregateRoot::class, 'id'))->setValue($menuAccess, new MenuAccessId($id));
        $this->menuAccesses[$id] = $menuAccess;
        $this->calls[] = "add {$id}";
    }

    public function addCopy(MenuAccess $copy, MenuAccessId $originalId): void
    {
        $this->add($copy);
        $this->calls[] = "copy links of {$originalId->value}";
    }

    public function update(MenuAccess $menuAccess, MenuAccess $previous): void
    {
        $this->menuAccesses[$menuAccess->id()->value] = $menuAccess;
        $this->calls[] = "update {$menuAccess->id()->value}";
    }

    public function delete(MenuAccessId $id): void
    {
        unset($this->menuAccesses[$id->value]);
        $this->calls[] = "delete {$id->value}";
    }

    public function refreshMemberSessions(MenuAccessId $id): void
    {
        $this->calls[] = "refresh {$id->value}";
    }
}
