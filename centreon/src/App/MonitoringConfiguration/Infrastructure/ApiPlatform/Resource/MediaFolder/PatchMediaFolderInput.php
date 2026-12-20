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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\MediaFolder;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvided;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Every key is optional: a key left out leaves the value untouched.
 *
 * Do not add an `id` property here: it would flip a missing-folder 404 into a 422 via
 * InvalidReferenceExceptionListener.
 */
final readonly class PatchMediaFolderInput
{
    /**
     * @param ?string $comment null or a blank text clears it
     */
    public function __construct(
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true),
            new Assert\Length(max: MediaDirectory::MAX_LENGTH),
            new Assert\Regex(pattern: MediaDirectory::PATTERN, htmlPattern: '[a-zA-Z0-9_-]+', message: 'The folder name may only contain letters, digits, "_" and "-".'),
            new Assert\Choice(choices: MediaDirectory::SYSTEM_NAMES, match: false, message: 'This folder name is reserved.'),
        ])]
        public ?string $name = null,

        #[Assert\Length(max: MediaFolder::COMMENT_MAX_LENGTH)]
        public ?string $comment = null,
    ) {
    }
}
