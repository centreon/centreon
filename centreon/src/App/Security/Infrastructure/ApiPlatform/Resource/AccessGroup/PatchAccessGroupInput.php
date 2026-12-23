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

namespace App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup;

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvided;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Every key is optional: a key left out leaves the property untouched. None can be null.
 *
 * Do not add an `accessGroupId` property here: it would flip a missing-group 404 into a 422 via
 * InvalidReferenceExceptionListener.
 */
final readonly class PatchAccessGroupInput
{
    /**
     * @param ?list<int> $contactIds
     * @param ?list<int> $contactGroupIds
     * @param ?list<int> $menuAccessIds
     * @param ?list<int> $actionAccessIds
     * @param ?list<int> $resourceAccessIds
     */
    public function __construct(
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: 'trim'),
            new Assert\Length(max: AccessGroupName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: AccessGroupName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateAccessGroupInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public ?string $name = null,
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: 'trim'),
            new Assert\Length(max: AccessGroup::ALIAS_MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: AccessGroupName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateAccessGroupInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public ?string $alias = null,
        #[NotNullWhenProvided]
        public ?bool $activated = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateAccessGroupInput::MAX_LINKS)]
        public ?array $contactIds = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateAccessGroupInput::MAX_LINKS)]
        public ?array $contactGroupIds = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateAccessGroupInput::MAX_LINKS)]
        public ?array $menuAccessIds = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateAccessGroupInput::MAX_LINKS)]
        public ?array $actionAccessIds = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateAccessGroupInput::MAX_LINKS)]
        public ?array $resourceAccessIds = null,
    ) {
    }
}
