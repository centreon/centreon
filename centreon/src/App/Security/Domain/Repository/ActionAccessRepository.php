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

use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Exception\ActionAccessNotFoundException;
use App\Security\Domain\Repository\Criteria\ActionAccessCriteria;
use App\Shared\Domain\Collection;

/**
 * The links to the rules of a Cloud platform (Resource Access Management), which share the table of the access groups,
 * are left out of every read, and a change of the action access leaves them in place. So is an action stored under a
 * name AccessActionEnum does not have.
 */
interface ActionAccessRepository
{
    /**
     * Ordered by the criteria's sort, then by id; only the page its pagination asks for, if any.
     *
     * @return \IteratorAggregate<int, ActionAccess>&\Countable
     */
    public function findAll(ActionAccessCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * @throws ActionAccessNotFoundException
     */
    public function getById(ActionAccessId $id): ActionAccess;

    /**
     * The action accesses among the given ids, in no particular order; an unknown id is left out.
     *
     * @param Collection<ActionAccessId> $ids
     *
     * @return Collection<ActionAccess>
     */
    public function findByIds(Collection $ids): Collection;

    /**
     * Whether another action access has this name, compared as the database collation does.
     */
    public function isNameUsed(ActionAccessName $name, ?ActionAccessId $excludingId = null): bool;

    /**
     * Whether the name fits in its column, where the characters refused in a new name take more room.
     */
    public function canStoreName(ActionAccessName $name): bool;

    /**
     * Stores a new action access with its links and its actions, and gives it its id.
     */
    public function add(ActionAccess $actionAccess): void;

    /**
     * Stores a copy like a new action access, with the description of its original as it is stored and
     * every link and action, those left out of the reads included.
     */
    public function addCopy(ActionAccess $copy, ActionAccessId $originalId): void;

    /**
     * @param ActionAccess $previous the action access as read, before its change
     */
    public function update(ActionAccess $actionAccess, ActionAccess $previous): void;

    /**
     * Deletes the action access, its links and its actions.
     */
    public function delete(ActionAccessId $id): void;

    /**
     * Has the opened sessions of the members of the linked groups, direct or through a contact group, read their
     * rights again.
     */
    public function refreshMemberSessions(ActionAccessId $id): void;
}
