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

final readonly class MediaSynchronizationOutput
{
    public const MAX_SKIPPED_LISTED = 100;

    /**
     * @param int $filesSkipped files left unregistered on disk, all counted
     * @param array<string, int> $skippedByReason the files skipped for each reason, every reason included
     * @param list<MediaSkippedFileOutput> $skipped the first 100 files skipped, by folder then file name
     */
    public function __construct(
        public int $foldersAdded,
        public int $imagesAdded,
        public int $imagesRemoved,
        public int $filesSkipped,
        public array $skippedByReason,
        #[ApiProperty(genId: false)]
        public array $skipped,
    ) {
    }
}
