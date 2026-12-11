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

namespace App\Performance\Domain\Repository;

use App\Performance\Domain\Exception\SavedGraphLimitReachedException;
use App\Performance\Domain\Exception\SavedGraphNameAlreadyUsedException;
use App\Performance\Domain\Model\SavedGraph;

/**
 * Saved graphs, always read through their owner: a graph that belongs to someone else is never found, exactly as
 * if it did not exist.
 */
interface SavedGraphRepository
{
    /**
     * The graphs of one owner, ordered by name. A graph that cannot be read is left out (and logged).
     *
     * @return list<SavedGraph>
     */
    public function findOwnedBy(int $ownerId): array;

    /**
     * Null for a graph of another owner, and for one that cannot be read (logged).
     */
    public function findOneOwnedBy(int $id, int $ownerId): ?SavedGraph;

    /**
     * Whether the owner has that graph, readable or not.
     */
    public function isOwnedBy(int $id, int $ownerId): bool;

    /**
     * Adds the graph unless its owner already keeps SavedGraph::MAX_PER_OWNER graphs: the count and the insert are
     * one transaction, so saving many graphs at once cannot get past the bound.
     *
     * @throws SavedGraphNameAlreadyUsedException
     * @throws SavedGraphLimitReachedException
     */
    public function add(SavedGraph $graph): SavedGraph;

    /**
     * @throws SavedGraphNameAlreadyUsedException
     */
    public function update(SavedGraph $graph): void;

    /**
     * Deletes the graph of that owner, if any: readable or not.
     */
    public function deleteOwnedBy(int $id, int $ownerId): void;
}
