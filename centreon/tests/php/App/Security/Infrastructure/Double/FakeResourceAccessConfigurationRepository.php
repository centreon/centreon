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

use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Exception\ResourceAccessNotFoundException;
use App\Security\Domain\Repository\Criteria\ResourceAccessCriteria;
use App\Security\Domain\Repository\ResourceAccessConfigurationRepository;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

final class FakeResourceAccessConfigurationRepository implements ResourceAccessConfigurationRepository
{
    /** @var array<int, ResourceAccess> */
    public array $resourceAccesses = [];

    /** @var list<string> the writes, in order */
    public array $calls = [];

    /**
     * @return Collection<ResourceAccess>
     */
    public function findAll(ResourceAccessCriteria $criteria): Collection
    {
        return new Collection(array_values($this->resourceAccesses), ResourceAccess::class);
    }

    public function getById(ResourceAccessId $id): ResourceAccess
    {
        return $this->resourceAccesses[$id->value] ?? throw new ResourceAccessNotFoundException($id->value);
    }

    public function findByIds(Collection $ids): Collection
    {
        $wanted = array_map(static fn (ResourceAccessId $id): int => $id->value, $ids->toArray());

        return new Collection(array_values(array_intersect_key($this->resourceAccesses, array_flip($wanted))), ResourceAccess::class);
    }

    public function isNameUsed(ResourceAccessName $name, ?ResourceAccessId $excludingId = null): bool
    {
        foreach ($this->resourceAccesses as $id => $resourceAccess) {
            if ($resourceAccess->name->value === $name->value && $id !== $excludingId?->value) {
                return true;
            }
        }

        return false;
    }

    public function canStoreName(ResourceAccessName $name): bool
    {
        return true;
    }

    public function add(ResourceAccess $resourceAccess): void
    {
        $id = $this->resourceAccesses === [] ? 1 : max(array_keys($this->resourceAccesses)) + 1;
        (new \ReflectionProperty(AggregateRoot::class, 'id'))->setValue($resourceAccess, new ResourceAccessId($id));
        $this->resourceAccesses[$id] = $resourceAccess;
        $this->calls[] = "add {$id}";
    }

    public function addCopy(ResourceAccess $copy, ResourceAccessId $originalId): void
    {
        $this->add($copy);
        $this->calls[] = "copy links of {$originalId->value}";
    }

    public function update(ResourceAccess $resourceAccess, ResourceAccess $previous): void
    {
        $this->resourceAccesses[$resourceAccess->id()->value] = $resourceAccess;
        $this->calls[] = "update {$resourceAccess->id()->value}";
    }

    public function delete(ResourceAccessId $id): void
    {
        unset($this->resourceAccesses[$id->value]);
        $this->calls[] = "delete {$id->value}";
    }

    public function refreshMemberAccesses(ResourceAccessId $id): void
    {
        $this->calls[] = "refresh {$id->value}";
    }
}
