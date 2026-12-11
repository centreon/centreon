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

namespace App\Performance\Domain\Exception;

use App\Performance\Domain\Model\SavedGraph;
use App\Shared\Domain\Exception\AggregateConflictException;

/**
 * The owner already keeps SavedGraph::MAX_PER_OWNER graphs. Answered 422 rather than the 409 of
 * AggregateConflictException: it is a bound on the owner's graphs, not a conflict with one of them.
 */
final class SavedGraphLimitReachedException extends AggregateConflictException
{
    public function __construct()
    {
        parent::__construct(
            ['limit' => SavedGraph::MAX_PER_OWNER],
            sprintf('You cannot keep more than %d saved graphs: delete one first.', SavedGraph::MAX_PER_OWNER),
        );
    }
}
