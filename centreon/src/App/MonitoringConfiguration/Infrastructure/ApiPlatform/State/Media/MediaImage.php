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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media;

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaFileInfo;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;

/**
 * An image with what the page shows beside its stored data, fetched before it is transformed.
 */
final readonly class MediaImage
{
    /**
     * @param ?MediaFileInfo $fileInfo null when the file is missing from disk
     * @param bool $detailed whether the references are shown per kind
     */
    public function __construct(
        public Media $media,
        public MediaUsage $usage,
        public ?MediaFileInfo $fileInfo,
        public bool $detailed = false,
    ) {
    }
}
