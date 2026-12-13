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
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleMediaFolder;
use App\MonitoringConfiguration\Infrastructure\Validator\ValidMediaFile;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One file of a multipart upload, read from the form fields by
 * {@see \App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\UploadMediaInputProvider}: a field
 * whose value has the wrong type is kept as sent, so that it answers as an invalid field.
 */
#[Assert\Expression(
    '(this.folderId === null) !== (this.folderName === null)',
    message: 'Send either "folder_id" or "folder_name".',
)]
final class UploadMediaInput
{
    public function __construct(
        #[Assert\NotNull(message: 'A file is required.')]
        #[ValidMediaFile]
        public ?UploadedFile $file = null,

        #[Assert\Sequentially([
            new Assert\Type('integer', message: 'The folder id must be a positive integer.'),
            new Assert\Positive(message: 'The folder id must be a positive integer.'),
            new AccessibleMediaFolder(),
        ])]
        public int|string|null $folderId = null,

        #[Assert\Sequentially([
            new Assert\Length(min: 1, max: MediaDirectory::MAX_LENGTH),
            new Assert\Regex(pattern: MediaDirectory::PATTERN, htmlPattern: '[a-zA-Z0-9_-]+', message: 'The folder name may only contain letters, digits, "_" and "-".'),
            new Assert\Choice(choices: MediaDirectory::SYSTEM_NAMES, match: false, message: 'This folder name is reserved.'),
        ])]
        public ?string $folderName = null,

        #[Assert\Length(max: Media::COMMENT_MAX_LENGTH)]
        public ?string $comment = null,

        #[Assert\Type('bool', message: 'The overwrite field must be true or false.')]
        public bool|string $overwrite = false,
    ) {
    }
}
