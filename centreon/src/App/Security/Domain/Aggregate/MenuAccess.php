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
 * Gives the members of the access groups it is linked to a right on pages of the menu.
 *
 * @extends AggregateRoot<MenuAccessId>
 */
final class MenuAccess extends AggregateRoot
{
    public const ALIAS_MAX_LENGTH = 255;

    /** The size of the `acl_topology.acl_comments` column. */
    public const COMMENT_MAX_BYTES = 65535;

    /** @var list<int> sorted, without duplicates */
    public readonly array $accessGroupIds;

    /**
     * @param array<int> $accessGroupIds
     */
    public function __construct(
        ?MenuAccessId $id,
        public readonly MenuAccessName $name,
        public readonly string $alias = '',
        public readonly string $comment = '',
        public readonly bool $isActivated = true,
        array $accessGroupIds = [],
        public readonly MenuPageRights $pageRights = new MenuPageRights(),
    ) {
        parent::__construct($id);

        Assert::maxLength($alias, self::ALIAS_MAX_LENGTH);
        Assert::lessThanEq(mb_strlen($comment, '8bit'), self::COMMENT_MAX_BYTES);
        Assert::allPositiveInteger($accessGroupIds);
        $accessGroupIds = array_values(array_unique($accessGroupIds));
        sort($accessGroupIds);

        $this->accessGroupIds = $accessGroupIds;
    }

    /**
     * This menu access with the provided properties replaced: null keeps the current one.
     *
     * @param ?array<int> $accessGroupIds
     */
    public function with(
        ?MenuAccessName $name = null,
        ?string $alias = null,
        ?string $comment = null,
        ?bool $isActivated = null,
        ?array $accessGroupIds = null,
        ?MenuPageRights $pageRights = null,
    ): self {
        return new self(
            id: $this->id(),
            name: $name ?? $this->name,
            alias: $alias ?? $this->alias,
            comment: $comment ?? $this->comment,
            isActivated: $isActivated ?? $this->isActivated,
            accessGroupIds: $accessGroupIds ?? $this->accessGroupIds,
            pageRights: $pageRights ?? $this->pageRights,
        );
    }

    /**
     * Whether both hold the same values, their status aside.
     */
    public function hasSameContentAs(self $other): bool
    {
        return $this->name->value === $other->name->value
            && $this->alias === $other->alias
            && $this->comment === $other->comment
            && $this->accessGroupIds === $other->accessGroupIds
            && $this->pageRights->byPageId === $other->pageRights->byPageId;
    }

    /**
     * A copy of this menu access under another name, with no id until it is stored.
     */
    public function duplicate(MenuAccessName $name): self
    {
        return new self(null, $name, $this->alias, $this->comment, $this->isActivated, $this->accessGroupIds, $this->pageRights);
    }
}
