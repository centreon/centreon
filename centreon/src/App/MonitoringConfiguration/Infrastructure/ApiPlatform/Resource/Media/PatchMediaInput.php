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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media;

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleMediaFolder;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvided;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Every key is optional: a key left out leaves the value untouched. The image keeps its id.
 *
 * Do not add an `id` property here: it would flip a missing-image 404 into a 422 via
 * InvalidReferenceExceptionListener.
 */
final readonly class PatchMediaInput
{
    /** Room left for the longest extension and its dot (".jpeg"). */
    public const NAME_MAX_LENGTH = MediaName::MAX_LENGTH - 5;

    /**
     * @param ?string $name the new name, without extension: the extension never changes
     * @param ?int $folderId the folder to move the image to
     * @param ?string $comment null or a blank text clears it
     */
    public function __construct(
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\Length(min: 1, max: self::NAME_MAX_LENGTH),
            new Assert\Regex(pattern: MediaName::BASE_NAME_PATTERN, htmlPattern: '[a-zA-Z0-9_-]+', message: 'The name may only contain letters, digits, "_" and "-".'),
        ])]
        public ?string $name = null,

        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\Positive(),
            new AccessibleMediaFolder(),
        ])]
        public ?int $folderId = null,

        #[Assert\Length(max: Media::COMMENT_MAX_LENGTH)]
        public ?string $comment = null,
    ) {
    }
}
