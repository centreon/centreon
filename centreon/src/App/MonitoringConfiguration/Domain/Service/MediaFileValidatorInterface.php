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

namespace App\MonitoringConfiguration\Domain\Service;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaExtensionEnum;
use App\MonitoringConfiguration\Domain\Exception\InvalidMediaFileException;

/**
 * Tells whether a file is an image that may be stored, from its bytes rather than its name: its size is
 * within {@see \App\MonitoringConfiguration\Domain\Aggregate\Media\Media::MAX_FILE_SIZE}, its detected
 * content type is the one of its extension, a raster image decodes, and an SVG image is rid of anything
 * active (scripts, event handlers, external references) before it is stored.
 */
interface MediaFileValidatorInterface
{
    /**
     * The content to store for a file sent by a user.
     *
     * @param string $path a file the request handed over, outside the media root
     *
     * @throws InvalidMediaFileException
     */
    public function validateUploadedFile(string $path, MediaExtensionEnum $extension): string;

    /**
     * The content to store for a content already read, such as a file found in the media root: the same
     * bytes, except for a sanitized SVG image.
     *
     * @throws InvalidMediaFileException
     */
    public function validateContent(string $content, MediaExtensionEnum $extension): string;
}
