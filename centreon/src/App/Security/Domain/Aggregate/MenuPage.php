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

namespace App\Security\Domain\Aggregate;

/**
 * An entry of the menu, whatever its level, as a menu access can open it.
 */
final readonly class MenuPage
{
    /**
     * @param string $name in English, as stored
     * @param ?int $parentId null for an entry of the first level
     * @param ?string $section the title its entry is under among those of the same parent, if any
     * @param bool $hasReadOnlyRight whether it tells reading from writing; otherwise it is either accessible or not
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?int $parentId,
        public ?string $section,
        public bool $hasReadOnlyRight,
    ) {
    }
}
