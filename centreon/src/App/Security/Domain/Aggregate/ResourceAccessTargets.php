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
 * What a resource access lists, by type: ids sorted, without duplicates. A type included as a whole has no id.
 */
final readonly class ResourceAccessTargets
{
    /** @var array<string, list<int>> by the value of the type */
    private array $idsByType;

    /** @var array<string, true> by the value of the type */
    private array $wholeTypes;

    /**
     * @param array<string, array<int>> $idsByType by the value of the type; a type left out has no id
     * @param array<string, bool> $includesAll by the value of the type; a type left out is not included as a whole
     */
    public function __construct(array $idsByType = [], array $includesAll = [])
    {
        $wholeTypes = [];
        foreach (array_keys(array_filter($includesAll)) as $type) {
            Assert::true(ResourceAccessTargetTypeEnum::from($type)->canBeIncludedAsAWhole());
            $wholeTypes[$type] = true;
        }

        $normalized = [];
        foreach ($idsByType as $type => $ids) {
            Assert::allPositiveInteger($ids);
            $ids = array_values(array_unique($ids));
            sort($ids);
            $normalized[ResourceAccessTargetTypeEnum::from($type)->value] = $ids;
        }

        $this->wholeTypes = $wholeTypes;
        $this->idsByType = array_diff_key($normalized, $wholeTypes);
    }

    /**
     * @return list<int>
     */
    public function of(ResourceAccessTargetTypeEnum $type): array
    {
        return $this->idsByType[$type->value] ?? [];
    }

    public function includesAll(ResourceAccessTargetTypeEnum $type): bool
    {
        return isset($this->wholeTypes[$type->value]);
    }

    /**
     * @return list<ResourceAccessTargetTypeEnum>
     */
    public function wholeTypes(): array
    {
        return array_values(array_filter(ResourceAccessTargetTypeEnum::cases(), $this->includesAll(...)));
    }

    public function equals(self $other): bool
    {
        foreach (ResourceAccessTargetTypeEnum::cases() as $type) {
            if ($this->includesAll($type) !== $other->includesAll($type) || $this->of($type) !== $other->of($type)) {
                return false;
            }
        }

        return true;
    }

    /**
     * These targets with the given types replaced; the types left out are kept.
     *
     * @param array<string, array<int>> $idsByType by the value of the type
     * @param array<string, bool> $includesAll by the value of the type
     */
    public function replacing(array $idsByType, array $includesAll): self
    {
        return new self([...$this->idsByType, ...$idsByType], [...$this->wholeTypes, ...$includesAll]);
    }
}
