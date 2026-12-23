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

use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Exception\ActionAccessNotFoundException;
use App\Security\Domain\Repository\ActionAccessRepository;
use App\Security\Domain\Repository\Criteria\ActionAccessCriteria;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

final class FakeActionAccessRepository implements ActionAccessRepository
{
    /** @var array<int, ActionAccess> */
    public array $actionAccesses = [];

    /** @var list<string> the writes, in order */
    public array $calls = [];

    /**
     * @return Collection<ActionAccess>
     */
    public function findAll(ActionAccessCriteria $criteria): Collection
    {
        return new Collection(array_values($this->actionAccesses), ActionAccess::class);
    }

    public function getById(ActionAccessId $id): ActionAccess
    {
        return $this->actionAccesses[$id->value] ?? throw new ActionAccessNotFoundException($id->value);
    }

    public function findByIds(Collection $ids): Collection
    {
        $wanted = array_map(static fn (ActionAccessId $id): int => $id->value, $ids->toArray());

        return new Collection(array_values(array_intersect_key($this->actionAccesses, array_flip($wanted))), ActionAccess::class);
    }

    public function isNameUsed(ActionAccessName $name, ?ActionAccessId $excludingId = null): bool
    {
        foreach ($this->actionAccesses as $id => $actionAccess) {
            if ($actionAccess->name->value === $name->value && $id !== $excludingId?->value) {
                return true;
            }
        }

        return false;
    }

    public function canStoreName(ActionAccessName $name): bool
    {
        return true;
    }

    public function add(ActionAccess $actionAccess): void
    {
        $id = $this->actionAccesses === [] ? 1 : max(array_keys($this->actionAccesses)) + 1;
        (new \ReflectionProperty(AggregateRoot::class, 'id'))->setValue($actionAccess, new ActionAccessId($id));
        $this->actionAccesses[$id] = $actionAccess;
        $this->calls[] = "add {$id}";
    }

    public function addCopy(ActionAccess $copy, ActionAccessId $originalId): void
    {
        $this->add($copy);
        $this->calls[] = "copy links of {$originalId->value}";
    }

    public function update(ActionAccess $actionAccess, ActionAccess $previous): void
    {
        $this->actionAccesses[$actionAccess->id()->value] = $actionAccess;
        $this->calls[] = "update {$actionAccess->id()->value}";
    }

    public function delete(ActionAccessId $id): void
    {
        unset($this->actionAccesses[$id->value]);
        $this->calls[] = "delete {$id->value}";
    }

    public function refreshMemberSessions(ActionAccessId $id): void
    {
        $this->calls[] = "refresh {$id->value}";
    }
}
