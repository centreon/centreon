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

namespace App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment;

use App\Monitoring\Domain\Model\Comment\CommentText;
use App\Monitoring\Infrastructure\Validator\AccessibleMonitoredResources;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AddCommentsInput
{
    public const MAX_RESOURCES = 500;

    /**
     * @param list<CommentTargetInput> $resources
     */
    public function __construct(
        // Assert\Valid cannot be nested in Sequentially, so it runs alongside: AccessibleMonitoredResources skips its
        // lookup when a target's ids are invalid, leaving those violations to Valid.
        #[Assert\Valid]
        #[Assert\Sequentially([
            new Assert\Count(min: 1, max: self::MAX_RESOURCES),
            new AccessibleMonitoredResources(),
        ])]
        public array $resources,

        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: CommentText::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(
                pattern: CommentText::CONTROL_CHARACTERS_PATTERN,
                message: 'The comment must hold on one line, without control characters.',
                match: false,
            ),
        ])]
        public string $text,

        public bool $persistent = true,
    ) {
    }
}
