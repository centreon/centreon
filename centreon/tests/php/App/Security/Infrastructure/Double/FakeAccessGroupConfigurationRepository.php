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

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinkTarget;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Exception\AccessGroupNotFoundException;
use App\Security\Domain\Repository\AccessGroupConfigurationRepository;
use App\Security\Domain\Repository\Criteria\AccessGroupCriteria;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;

final class FakeAccessGroupConfigurationRepository implements AccessGroupConfigurationRepository
{
    /** @var array<int, AccessGroup> */
    public array $accessGroups = [];

    /** @var list<int> the ids that exist, whatever the link type */
    public array $targetIds = [];

    /** @var list<string> the writes, in order */
    public array $calls = [];

    public function findAll(AccessGroupCriteria $criteria): \IteratorAggregate&\Countable
    {
        return new Collection(array_values($this->accessGroups), AccessGroup::class);
    }

    public function getById(AccessGroupId $id): AccessGroup
    {
        return $this->accessGroups[$id->value] ?? throw new AccessGroupNotFoundException($id->value);
    }

    public function findByIds(Collection $ids): Collection
    {
        $wanted = array_map(static fn (AccessGroupId $id): int => $id->value, $ids->toArray());

        return new Collection(array_values(array_intersect_key($this->accessGroups, array_flip($wanted))), AccessGroup::class);
    }

    public function isNameUsed(AccessGroupName $name, ?AccessGroupId $excludingId = null): bool
    {
        foreach ($this->accessGroups as $id => $accessGroup) {
            if ($accessGroup->name->value === $name->value && $id !== $excludingId?->value) {
                return true;
            }
        }

        return false;
    }

    public function findLinkTargets(AccessGroupLinkTypeEnum $type, array $ids): Collection
    {
        return new Collection(
            array_map(
                static fn (int $id): AccessGroupLinkTarget => new AccessGroupLinkTarget($id, "{$type->value} {$id}"),
                array_values(array_intersect($ids, $this->targetIds)),
            ),
            AccessGroupLinkTarget::class,
        );
    }

    public function findLinkChoices(AccessGroupLinkTypeEnum $type, ?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable
    {
        return $this->findLinkTargets($type, $this->targetIds);
    }

    public function countIdentityProviderRules(Collection $ids): array
    {
        return [];
    }

    public function canStoreName(AccessGroupName $name): bool
    {
        return true;
    }

    public function add(AccessGroup $accessGroup): void
    {
        $id = $this->accessGroups === [] ? 1 : max(array_keys($this->accessGroups)) + 1;
        (new \ReflectionProperty(AggregateRoot::class, 'id'))->setValue($accessGroup, new AccessGroupId($id));
        $this->accessGroups[$id] = $accessGroup;
        $this->calls[] = "add {$id}";
    }

    public function addCopy(AccessGroup $copy, AccessGroupId $originalId): void
    {
        $this->add($copy);
        $this->calls[] = "copy links of {$originalId->value}";
    }

    public function update(AccessGroup $accessGroup, AccessGroup $previous): void
    {
        $this->accessGroups[$accessGroup->id()->value] = $accessGroup;
        $this->calls[] = "update {$accessGroup->id()->value}";
    }

    public function delete(AccessGroupId $id): void
    {
        unset($this->accessGroups[$id->value]);
        $this->calls[] = "delete {$id->value}";
    }

    public function refreshMemberSessions(AccessGroupId $id): void
    {
        $this->calls[] = "refresh {$id->value}";
    }
}
