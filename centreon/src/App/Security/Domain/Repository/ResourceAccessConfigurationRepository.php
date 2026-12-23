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

use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Exception\ResourceAccessNotFoundException;
use App\Security\Domain\Repository\Criteria\ResourceAccessCriteria;
use App\Shared\Domain\Collection;

/**
 * The resource accesses as Administration > ACL > Resources Access manages them; {@see ResourceAccessRepository} tells
 * what they give to a user. Those locked by Centreon and those of a Cloud platform (Resource Access Management) are left
 * out. So are the links to the rules of a Cloud platform, which share the table of the access groups: a change leaves
 * them in place.
 */
interface ResourceAccessConfigurationRepository
{
    /**
     * Ordered by the criteria's sort, then by id; only the page its pagination asks for, if any. The ids of the targets,
     * which can be a lot, are left out: only the types included as a whole are read.
     *
     * @return \IteratorAggregate<int, ResourceAccess>&\Countable
     */
    public function findAll(ResourceAccessCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * @throws ResourceAccessNotFoundException
     */
    public function getById(ResourceAccessId $id): ResourceAccess;

    /**
     * The resource accesses among the given ids, in no particular order; an unknown id is left out.
     *
     * @param Collection<ResourceAccessId> $ids
     *
     * @return Collection<ResourceAccess>
     */
    public function findByIds(Collection $ids): Collection;

    /**
     * Whether another resource access has this name, compared as the database collation does.
     */
    public function isNameUsed(ResourceAccessName $name, ?ResourceAccessId $excludingId = null): bool;

    /**
     * Whether the name fits in its column, where the characters refused in a new name take more room.
     */
    public function canStoreName(ResourceAccessName $name): bool;

    /**
     * Stores a new resource access with its links and its targets, and gives it its id.
     */
    public function add(ResourceAccess $resourceAccess): void;

    /**
     * Stores a copy like a new resource access, with the description of its original as it is stored and
     * every link and target, those left out of the reads included.
     */
    public function addCopy(ResourceAccess $copy, ResourceAccessId $originalId): void;

    /**
     * @param ResourceAccess $previous the resource access as read, before its change
     */
    public function update(ResourceAccess $resourceAccess, ResourceAccess $previous): void;

    /**
     * Deletes the resource access, its links and its targets.
     */
    public function delete(ResourceAccessId $id): void;

    /**
     * Has the rights of the members of the linked groups computed again: by the `centAcl` cron on its next run, and in
     * their opened sessions, a member through a contact group included.
     */
    public function refreshMemberAccesses(ResourceAccessId $id): void;
}
