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

use App\Security\Domain\Aggregate\LinkedAccessGroup;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Exception\MenuAccessNotFoundException;
use App\Security\Domain\Repository\Criteria\MenuAccessCriteria;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;

/**
 * The links to the rules of a Cloud platform (Resource Access Management), which share the table of the access groups,
 * are left out of every read, and a change of the menu access leaves them in place.
 */
interface MenuAccessRepository
{
    /**
     * Ordered by the criteria's sort, then by id; only the page its pagination asks for, if any.
     *
     * @return \IteratorAggregate<int, MenuAccess>&\Countable
     */
    public function findAll(MenuAccessCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * @throws MenuAccessNotFoundException
     */
    public function getById(MenuAccessId $id): MenuAccess;

    /**
     * The menu accesses among the given ids, in no particular order; an unknown id is left out.
     *
     * @param Collection<MenuAccessId> $ids
     *
     * @return Collection<MenuAccess>
     */
    public function findByIds(Collection $ids): Collection;

    /**
     * Whether another menu access has this name, compared as the database collation does.
     */
    public function isNameUsed(MenuAccessName $name, ?MenuAccessId $excludingId = null): bool;

    /**
     * The access groups among the ids, by name; an unknown id is left out.
     *
     * @param list<int> $ids
     *
     * @return Collection<LinkedAccessGroup>
     */
    public function findAccessGroups(array $ids): Collection;

    /**
     * The access groups a menu access can be linked to, by name.
     *
     * @return \IteratorAggregate<int, LinkedAccessGroup>&\Countable
     */
    public function findAccessGroupChoices(?string $name, ?Pagination $pagination): \IteratorAggregate&\Countable;

    /**
     * Stores a new menu access with its links and its rights, and gives it its id.
     */
    public function add(MenuAccess $menuAccess): void;

    /**
     * Stores a copy like a new menu access, with every link of its original, those left out of the reads included.
     */
    public function addCopy(MenuAccess $copy, MenuAccessId $originalId): void;

    /**
     * @param MenuAccess $previous the menu access as read, before its change
     */
    public function update(MenuAccess $menuAccess, MenuAccess $previous): void;

    /**
     * Deletes the menu access, its links and its rights.
     */
    public function delete(MenuAccessId $id): void;

    /**
     * Has the opened sessions of the members of the linked groups, direct or through a contact group, read their
     * menus again.
     */
    public function refreshMemberSessions(MenuAccessId $id): void;
}
