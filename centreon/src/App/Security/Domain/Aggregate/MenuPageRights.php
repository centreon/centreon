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

use Webmozart\Assert\Assert;

/**
 * The right given on each page, by page id: a page left out is not accessible.
 */
final readonly class MenuPageRights
{
    /** @var array<int, MenuPageRightEnum> sorted by page id */
    public array $byPageId;

    /**
     * @param array<int, MenuPageRightEnum> $byPageId
     */
    public function __construct(array $byPageId = [])
    {
        Assert::allPositiveInteger(array_keys($byPageId));
        Assert::allIsInstanceOf($byPageId, MenuPageRightEnum::class);
        ksort($byPageId);

        $this->byPageId = $byPageId;
    }

    /**
     * @return list<int>
     */
    public function pageIds(): array
    {
        return array_keys($this->byPageId);
    }

    /**
     * The rights the other set does not hold: on a page of its own, or a different one on the same page.
     */
    public function without(self $other): self
    {
        return new self(array_filter(
            $this->byPageId,
            static fn (MenuPageRightEnum $right, int $pageId): bool => ($other->byPageId[$pageId] ?? null) !== $right,
            \ARRAY_FILTER_USE_BOTH,
        ));
    }
}
