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

use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\MenuPageRights;

/**
 * A partial update: null leaves a property as it is; an empty text, list or set of rights clears it.
 */
final readonly class PatchMenuAccessCommand
{
    /**
     * @param ?list<int> $accessGroupIds
     */
    public function __construct(
        public MenuAccessId $id,
        public ActingUser $actor,
        public ?MenuAccessName $name = null,
        public ?string $alias = null,
        public ?string $comment = null,
        public ?bool $isActivated = null,
        public ?array $accessGroupIds = null,
        public ?MenuPageRights $pageRights = null,
    ) {
    }

    public function changesStatusOnly(): bool
    {
        return $this->isActivated !== null
            && ! $this->name instanceof MenuAccessName
            && $this->alias === null
            && $this->comment === null
            && $this->accessGroupIds === null
            && ! $this->pageRights instanceof MenuPageRights;
    }
}
