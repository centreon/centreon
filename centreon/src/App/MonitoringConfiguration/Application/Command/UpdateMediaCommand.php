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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\NoValue;

/**
 * Renames, moves or comments an image: every field left to {@see NoValue} is untouched. The image keeps its id,
 * so what references it keeps its image.
 */
final readonly class UpdateMediaCommand
{
    /**
     * @param NoValue|string $baseName the new name without extension: the extension never changes
     * @param NoValue|MediaDirectoryId $folderId the folder to move the image to
     * @param NoValue|string|null $comment null or a blank text clears it
     * @param ActingUser $actor whose image folders bound both the image and its target folder
     */
    public function __construct(
        public MediaId $id,
        public NoValue|string $baseName,
        public NoValue|MediaDirectoryId $folderId,
        public NoValue|string|null $comment,
        public ActingUser $actor,
    ) {
    }
}
