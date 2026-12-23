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
 * The ids an Access Group is linked to, by type: sorted, without duplicates.
 */
final readonly class AccessGroupLinks
{
    /** @var array<string, list<int>> one entry per link type, by its value */
    private array $idsByType;

    /**
     * @param array<string, array<int>> $idsByType by link type value; a type left out has no link
     */
    public function __construct(array $idsByType = [])
    {
        $normalized = [];
        foreach ($idsByType as $type => $ids) {
            Assert::allPositiveInteger($ids);
            $ids = array_values(array_unique($ids));
            sort($ids);
            $normalized[AccessGroupLinkTypeEnum::from($type)->value] = $ids;
        }

        $this->idsByType = $normalized;
    }

    /**
     * @return list<int>
     */
    public function of(AccessGroupLinkTypeEnum $type): array
    {
        return $this->idsByType[$type->value] ?? [];
    }

    /**
     * These links with the given types replaced; the types left out are kept.
     *
     * @param array<string, array<int>> $idsByType by link type value
     */
    public function replacing(array $idsByType): self
    {
        return new self([...$this->idsByType, ...$idsByType]);
    }

    public function equals(self $other): bool
    {
        foreach (AccessGroupLinkTypeEnum::cases() as $type) {
            if ($this->of($type) !== $other->of($type)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The links the other set does not hold.
     */
    public function without(self $other): self
    {
        $added = [];
        foreach (AccessGroupLinkTypeEnum::cases() as $type) {
            $added[$type->value] = array_diff($this->of($type), $other->of($type));
        }

        return new self($added);
    }
}
