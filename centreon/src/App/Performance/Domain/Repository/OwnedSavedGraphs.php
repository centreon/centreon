<?php

/*
 * Copyright 2005 - 2026 Centreon (https://www.centreon.com/)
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

use App\Performance\Domain\Model\SavedGraph;

/**
 * The graphs of one owner: those that can be read, ordered by name, and the ids of those that cannot, which the
 * caller reports. One unreadable graph does not hide the others.
 */
final readonly class OwnedSavedGraphs
{
    /**
     * @param list<SavedGraph> $graphs
     * @param list<int> $unreadableIds
     */
    public function __construct(
        public array $graphs,
        public array $unreadableIds = [],
    ) {
    }
}
