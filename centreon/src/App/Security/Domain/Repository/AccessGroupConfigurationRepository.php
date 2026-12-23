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

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinkTarget;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Exception\AccessGroupNotFoundException;
use App\Security\Domain\Repository\Criteria\AccessGroupCriteria;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;

/**
 * The Access Groups as an administrator configures them, where {@see AccessGroupRepository} tells what the groups
 * give to a user. The rules of a Cloud platform (Resource Access Management) share their table: they are left out of
 * every read and write, as if they did not exist. So are the links to the resource accesses Centreon manages itself,
 * which a change of the group leaves in place.
 */
interface AccessGroupConfigurationRepository
{
    /**
     * Ordered by the criteria's sort, then by id; only the page its pagination asks for, if any.
     *
     * @return \IteratorAggregate<int, AccessGroup>&\Countable
     */
    public function findAll(AccessGroupCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * @throws AccessGroupNotFoundException
     */
    public function getById(AccessGroupId $id): AccessGroup;

    /**
     * The groups among the given ids, in no particular order; an unknown id is left out.
     *
     * @param Collection<AccessGroupId> $ids
     *
     * @return Collection<AccessGroup>
     */
    public function findByIds(Collection $ids): Collection;

    /**
     * Whether another group has this name, compared as the database collation does.
     */
    public function isNameUsed(AccessGroupName $name, ?AccessGroupId $excludingId = null): bool;

    /**
     * Whether the name fits in its column, where the characters refused in a new name take more room.
     */
    public function canStoreName(AccessGroupName $name): bool;

    /**
     * The entities of the given type among the ids, by name; an unknown id is left out.
     *
     * @param list<int> $ids
     *
     * @return Collection<AccessGroupLinkTarget>
     */
    public function findLinkTargets(AccessGroupLinkTypeEnum $type, array $ids): Collection;

    /**
     * The entities a group can be linked to, by name. Administrators are left out: no group restricts them.
     *
     * @return \IteratorAggregate<int, AccessGroupLinkTarget>&\Countable
     */
    public function findLinkChoices(AccessGroupLinkTypeEnum $type, ?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable;

    /**
     * How many rules of the identity providers give each group to the users who log in: they go with the group.
     *
     * @param Collection<AccessGroupId> $ids
     *
     * @return array<int, int> by group id; a group without any is left out
     */
    public function countIdentityProviderRules(Collection $ids): array;

    /**
     * Stores a new group with its links, gives it its id and has its accesses computed.
     */
    public function add(AccessGroup $accessGroup): void;

    /**
     * Stores a copy like a new group, with every link of its original, those left out of the reads included.
     */
    public function addCopy(AccessGroup $copy, AccessGroupId $originalId): void;

    /**
     * Stores the changes of a group and of its links, and has its accesses computed again.
     *
     * @param AccessGroup $previous the group as read, before its change
     */
    public function update(AccessGroup $accessGroup, AccessGroup $previous): void;

    /**
     * Deletes the group and its links.
     */
    public function delete(AccessGroupId $id): void;

    /**
     * Has the opened sessions of the members of the group, direct or through a contact group, read their menus and
     * their actions again.
     */
    public function refreshMemberSessions(AccessGroupId $id): void;
}
