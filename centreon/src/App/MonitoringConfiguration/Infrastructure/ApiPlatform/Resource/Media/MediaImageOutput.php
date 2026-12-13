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

use ApiPlatform\Metadata\ApiProperty;

/**
 * An image as the image management shows it.
 */
final readonly class MediaImageOutput
{
    /**
     * @param string $name the file name without its extension: render it as plain text
     * @param string $path the file name in its folder, extension included
     * @param string $url root-relative URL of the file
     * @param ?string $comment render it as plain text, never as HTML
     * @param ?int $size in bytes, absent when the file is missing from disk
     * @param ?\DateTimeImmutable $updatedAt when the file was last written, absent when it is missing from disk
     * @param int $usedBy how many objects reference the image
     * @param ?MediaUsagesOutput $usages the references per kind, on a single image only
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public string $path,
        public string $url,
        #[ApiProperty(genId: false)]
        public MediaImageFolderOutput $folder,
        public ?string $comment,
        public ?int $size,
        public ?\DateTimeImmutable $updatedAt,
        public int $usedBy,
        #[ApiProperty(genId: false)]
        public ?MediaUsagesOutput $usages = null,
    ) {
    }
}
