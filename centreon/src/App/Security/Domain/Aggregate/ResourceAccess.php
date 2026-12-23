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
 * Opens resources to the members of the access groups it is linked to: hosts, services, image folders...
 *
 * @extends AggregateRoot<ResourceAccessId>
 */
final class ResourceAccess extends AggregateRoot
{
    public const DESCRIPTION_MAX_LENGTH = 255;

    /** The size of the `acl_resources.acl_res_comment` column. */
    public const COMMENT_MAX_BYTES = 65535;

    /** @var list<int> sorted, without duplicates */
    public readonly array $accessGroupIds;

    /**
     * @param array<int> $accessGroupIds
     */
    public function __construct(
        ?ResourceAccessId $id,
        public readonly ResourceAccessName $name,
        public readonly string $description = '',
        public readonly string $comment = '',
        public readonly bool $isActivated = true,
        array $accessGroupIds = [],
        public readonly ResourceAccessTargets $targets = new ResourceAccessTargets(),
    ) {
        parent::__construct($id);

        Assert::maxLength($description, self::DESCRIPTION_MAX_LENGTH);
        Assert::lessThanEq(mb_strlen($comment, '8bit'), self::COMMENT_MAX_BYTES);
        Assert::allPositiveInteger($accessGroupIds);
        $accessGroupIds = array_values(array_unique($accessGroupIds));
        sort($accessGroupIds);

        $this->accessGroupIds = $accessGroupIds;
    }

    /**
     * This resource access with the provided properties replaced: null keeps the current one.
     *
     * @param ?array<int> $accessGroupIds
     */
    public function with(
        ?ResourceAccessName $name = null,
        ?string $description = null,
        ?string $comment = null,
        ?bool $isActivated = null,
        ?array $accessGroupIds = null,
        ?ResourceAccessTargets $targets = null,
    ): self {
        return new self(
            id: $this->id(),
            name: $name ?? $this->name,
            description: $description ?? $this->description,
            comment: $comment ?? $this->comment,
            isActivated: $isActivated ?? $this->isActivated,
            accessGroupIds: $accessGroupIds ?? $this->accessGroupIds,
            targets: $targets ?? $this->targets,
        );
    }

    /**
     * Whether both hold the same values, their status aside.
     */
    public function hasSameContentAs(self $other): bool
    {
        return $this->name->value === $other->name->value
            && $this->description === $other->description
            && $this->comment === $other->comment
            && $this->accessGroupIds === $other->accessGroupIds
            && $this->targets->equals($other->targets);
    }

    /**
     * A copy of this resource access under another name, with no id until it is stored.
     */
    public function duplicate(ResourceAccessName $name): self
    {
        return new self(null, $name, $this->description, $this->comment, $this->isActivated, $this->accessGroupIds, $this->targets);
    }
}
