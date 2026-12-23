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
 * Allows the members of the access groups it is linked to to do some actions.
 *
 * @extends AggregateRoot<ActionAccessId>
 */
final class ActionAccess extends AggregateRoot
{
    public const DESCRIPTION_MAX_LENGTH = 255;

    /** @var list<int> sorted, without duplicates */
    public readonly array $accessGroupIds;

    /** @var list<AccessActionEnum> in the order of the enumeration, without duplicates */
    public readonly array $actions;

    /**
     * @param array<int> $accessGroupIds
     * @param array<AccessActionEnum> $actions
     */
    public function __construct(
        ?ActionAccessId $id,
        public readonly ActionAccessName $name,
        public readonly string $description = '',
        public readonly bool $isActivated = true,
        array $accessGroupIds = [],
        array $actions = [],
    ) {
        parent::__construct($id);

        Assert::maxLength($description, self::DESCRIPTION_MAX_LENGTH);
        Assert::allPositiveInteger($accessGroupIds);
        $accessGroupIds = array_values(array_unique($accessGroupIds));
        sort($accessGroupIds);
        Assert::allIsInstanceOf($actions, AccessActionEnum::class);

        $this->accessGroupIds = $accessGroupIds;
        $this->actions = array_values(array_filter(
            AccessActionEnum::cases(),
            static fn (AccessActionEnum $action): bool => in_array($action, $actions, true),
        ));
    }

    /**
     * This action access with the provided properties replaced: null keeps the current one.
     *
     * @param ?array<int> $accessGroupIds
     * @param ?array<AccessActionEnum> $actions
     */
    public function with(
        ?ActionAccessName $name = null,
        ?string $description = null,
        ?bool $isActivated = null,
        ?array $accessGroupIds = null,
        ?array $actions = null,
    ): self {
        return new self(
            id: $this->id(),
            name: $name ?? $this->name,
            description: $description ?? $this->description,
            isActivated: $isActivated ?? $this->isActivated,
            accessGroupIds: $accessGroupIds ?? $this->accessGroupIds,
            actions: $actions ?? $this->actions,
        );
    }

    /**
     * Whether both hold the same values, their status aside.
     */
    public function hasSameContentAs(self $other): bool
    {
        return $this->name->value === $other->name->value
            && $this->description === $other->description
            && $this->accessGroupIds === $other->accessGroupIds
            && $this->actions === $other->actions;
    }

    /**
     * A copy of this action access under another name, with no id until it is stored.
     */
    public function duplicate(ActionAccessName $name): self
    {
        return new self(null, $name, $this->description, $this->isActivated, $this->accessGroupIds, $this->actions);
    }

    /**
     * The actions this one allows and the other does not.
     *
     * @return list<AccessActionEnum>
     */
    public function actionsNotIn(self $other): array
    {
        return array_values(array_filter(
            $this->actions,
            static fn (AccessActionEnum $action): bool => ! in_array($action, $other->actions, true),
        ));
    }
}
