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

use App\Shared\Domain\Aggregate\AggregateRoot;
use Webmozart\Assert\Assert;

/**
 * Gives contacts and contact groups the menus, the actions and the resources they have access to.
 *
 * @extends AggregateRoot<AccessGroupId>
 */
final class AccessGroup extends AggregateRoot
{
    public const ALIAS_MAX_LENGTH = 255;

    public function __construct(
        ?AccessGroupId $id,
        public readonly AccessGroupName $name,
        public readonly string $alias,
        public readonly bool $isActivated = true,
        public readonly AccessGroupLinks $links = new AccessGroupLinks(),
    ) {
        parent::__construct($id);

        Assert::maxLength($alias, self::ALIAS_MAX_LENGTH);
    }

    /**
     * This group with the provided properties replaced: null keeps the current one.
     *
     * @param array<string, array<int>> $links by link type value; the types left out are kept
     */
    public function with(
        ?AccessGroupName $name = null,
        ?string $alias = null,
        ?bool $isActivated = null,
        array $links = [],
    ): self {
        return new self(
            id: $this->id(),
            name: $name ?? $this->name,
            alias: $alias ?? $this->alias,
            isActivated: $isActivated ?? $this->isActivated,
            links: $this->links->replacing($links),
        );
    }

    /**
     * Whether both hold the same values, their status aside.
     */
    public function hasSameContentAs(self $other): bool
    {
        return $this->name->value === $other->name->value
            && $this->alias === $other->alias
            && $this->links->equals($other->links);
    }

    /**
     * A copy of this group under another name, with the same links, and no id until it is stored.
     */
    public function duplicate(AccessGroupName $name): self
    {
        return new self(null, $name, $this->alias, $this->isActivated, $this->links);
    }
}
