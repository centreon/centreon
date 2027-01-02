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

use App\Shared\Domain\Collection;

/**
 * The pages and the actions that access rules give, added up.
 */
final readonly class GrantedRights
{
    /**
     * @param array<int, bool> $pages whether each page that opens can be written, by page number
     * @param list<string> $actions
     */
    public function __construct(
        public array $pages = [],
        public array $actions = [],
    ) {
    }

    public static function merge(self ...$rights): self
    {
        $pages = [];
        $actions = [];
        foreach ($rights as $right) {
            foreach ($right->pages as $page => $canWrite) {
                $pages[$page] = $canWrite || ($pages[$page] ?? false);
            }
            $actions = [...$actions, ...$right->actions];
        }

        return new self($pages, array_values(array_unique($actions)));
    }

    public function canWriteUnder(int $menu): bool
    {
        foreach ($this->pages as $page => $canWrite) {
            if ($canWrite && str_starts_with((string) $page, (string) $menu)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return Collection<SectionRights> the sections with a page that opens
     */
    public function bySection(): Collection
    {
        $counts = [];
        foreach ($this->pages as $page => $canWrite) {
            [$pages, $writablePages] = $counts[MenuSection::numberOf($page)] ?? [0, 0];
            $counts[MenuSection::numberOf($page)] = [$pages + 1, $writablePages + (int) $canWrite];
        }

        return new Collection(array_map(
            static fn (int $number, array $count): SectionRights => new SectionRights($number, ...$count),
            array_keys($counts),
            $counts,
        ), SectionRights::class);
    }
}
