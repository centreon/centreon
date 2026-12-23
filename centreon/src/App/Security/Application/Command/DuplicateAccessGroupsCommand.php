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

namespace App\Security\Application\Command;

use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

final readonly class DuplicateAccessGroupsCommand
{
    public const MAX_COPIES = 10;

    /**
     * @param Collection<AccessGroupId> $ids
     * @param int $copiesPerGroup how many copies of each group to make
     */
    public function __construct(
        public Collection $ids,
        public ActingUser $actor,
        public int $copiesPerGroup = 1,
    ) {
        Assert::range($copiesPerGroup, 1, self::MAX_COPIES);
    }
}
