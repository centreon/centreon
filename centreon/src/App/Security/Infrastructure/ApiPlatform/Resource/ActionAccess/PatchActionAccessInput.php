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

namespace App\Security\Infrastructure\ApiPlatform\Resource\ActionAccess;

use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvided;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Every key is optional: a key left out leaves the property untouched. None can be null.
 *
 * Do not add an `actionAccessId` property here: it would flip a missing-action-access 404 into a 422 via
 * InvalidReferenceExceptionListener.
 */
final readonly class PatchActionAccessInput
{
    /**
     * @param ?list<int> $accessGroupIds
     * @param ?list<AccessActionEnum> $actions
     */
    public function __construct(
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: 'trim'),
            new Assert\Length(max: ActionAccessName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: ActionAccessName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateActionAccessInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public ?string $name = null,
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\Length(max: ActionAccess::DESCRIPTION_MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: ActionAccessName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateActionAccessInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public ?string $description = null,
        #[NotNullWhenProvided]
        public ?bool $activated = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateActionAccessInput::MAX_LINKS)]
        public ?array $accessGroupIds = null,
        #[NotNullWhenProvided]
        public ?array $actions = null,
    ) {
    }
}
