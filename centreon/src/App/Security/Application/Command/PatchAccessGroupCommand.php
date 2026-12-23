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
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Aggregate\ActingUser;

/**
 * A partial update: null leaves a property as it is, as none can be cleared.
 */
final readonly class PatchAccessGroupCommand
{
    /**
     * @param array<string, list<int>> $links by link type value; the types left out are kept
     */
    public function __construct(
        public AccessGroupId $id,
        public ActingUser $actor,
        public ?AccessGroupName $name = null,
        public ?string $alias = null,
        public ?bool $isActivated = null,
        public array $links = [],
    ) {
    }
}
