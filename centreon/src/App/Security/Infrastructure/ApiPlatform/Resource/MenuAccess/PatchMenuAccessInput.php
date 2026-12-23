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

namespace App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess;

use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvided;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Every key is optional: a key left out leaves the property untouched. None can be null.
 *
 * Do not add a `menuAccessId` property here: it would flip a missing-menu-access 404 into a 422 via
 * InvalidReferenceExceptionListener.
 */
final readonly class PatchMenuAccessInput
{
    /**
     * @param ?list<int> $accessGroupIds
     * @param ?list<MenuPageRightInput> $pages
     */
    public function __construct(
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: 'trim'),
            new Assert\Length(max: MenuAccessName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: MenuAccessName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateMenuAccessInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public ?string $name = null,
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\Length(max: MenuAccess::ALIAS_MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: MenuAccessName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateMenuAccessInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public ?string $alias = null,
        #[NotNullWhenProvided]
        #[Assert\Length(max: MenuAccess::COMMENT_MAX_BYTES, countUnit: Assert\Length::COUNT_BYTES)]
        public ?string $comment = null,
        #[NotNullWhenProvided]
        public ?bool $activated = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateMenuAccessInput::MAX_LINKS)]
        public ?array $accessGroupIds = null,
        #[NotNullWhenProvided]
        #[Assert\Valid]
        #[Assert\Sequentially([
            new Assert\Count(max: CreateMenuAccessInput::MAX_LINKS),
            new Assert\Unique(normalizer: [MenuAccessInputMapper::class, 'pageId'], message: CreateMenuAccessInput::DUPLICATED_PAGE_MESSAGE),
        ])]
        public ?array $pages = null,
    ) {
    }
}
