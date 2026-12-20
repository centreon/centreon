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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\NoValue;

/**
 * Renames or comments an image folder: every field left to {@see NoValue} is untouched. Renaming renames its
 * directory, and the images keep their ids.
 */
final readonly class UpdateMediaFolderCommand
{
    /**
     * @param NoValue|string|null $comment null or a blank text clears it
     */
    public function __construct(
        public MediaDirectoryId $id,
        public NoValue|MediaDirectory $name,
        public NoValue|string|null $comment,
        public ActingUser $actor,
    ) {
    }
}
