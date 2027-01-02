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

namespace App\Security\Domain\Aggregate\AccessOverview;

/**
 * A first level of the menu, such as Monitoring, with the number of pages it holds.
 */
final readonly class MenuSection
{
    public function __construct(
        public int $number,
        public string $name,
        public int $pageCount,
    ) {
    }

    /**
     * A page carries the numbers of its parents: 50207 is in the section 5.
     */
    public static function numberOf(int $page): int
    {
        return (int) mb_substr((string) $page, 0, 1);
    }
}
