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
use App\Security\Infrastructure\Validator\ExistingAccessGroups;
use App\Security\Infrastructure\Validator\ExistingMenuPages;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The name and the alias are trimmed. The command handler checks that the name is free, for a 409 rather than a 422.
 */
final readonly class CreateMenuAccessInput
{
    public const MAX_LINKS = 10000;
    public const FORBIDDEN_CHARACTERS_MESSAGE = 'This value must not contain "<", ">", control characters nor HTML entities.';
    public const DUPLICATED_PAGE_MESSAGE = 'A page can only be given one right.';

    /**
     * @param list<int> $accessGroupIds
     * @param list<MenuPageRightInput> $pages
     */
    public function __construct(
        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: MenuAccessName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: MenuAccessName::FORBIDDEN_CHARACTERS_PATTERN, message: self::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public string $name,
        #[Assert\Sequentially([
            new Assert\Length(max: MenuAccess::ALIAS_MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: MenuAccessName::FORBIDDEN_CHARACTERS_PATTERN, message: self::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public string $alias = '',
        #[Assert\Length(max: MenuAccess::COMMENT_MAX_BYTES, countUnit: Assert\Length::COUNT_BYTES)]
        public string $comment = '',
        public bool $activated = true,
        #[Assert\Sequentially([new Assert\Count(max: self::MAX_LINKS), new IdList(), new ExistingAccessGroups()])]
        public array $accessGroupIds = [],
        #[Assert\Valid]
        #[Assert\Sequentially([
            new Assert\Count(max: self::MAX_LINKS),
            new Assert\Unique(normalizer: [MenuAccessInputMapper::class, 'pageId'], message: self::DUPLICATED_PAGE_MESSAGE),
            new ExistingMenuPages(),
        ])]
        public array $pages = [],
    ) {
    }
}
