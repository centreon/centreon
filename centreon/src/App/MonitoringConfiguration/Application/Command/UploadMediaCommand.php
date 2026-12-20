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
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\Security\Domain\Aggregate\ActingUser;

/**
 * Stores one image file sent by a user in one of their folders.
 */
final readonly class UploadMediaCommand
{
    /**
     * @param string $uploadedFilePath the file as the request handed it over, outside the media root: its content never travels in the command
     * @param ?string $comment null keeps the comment of a replaced image
     * @param bool $overwrite whether an image of the same name in the folder is replaced, keeping its id, rather than refused
     * @param ActingUser $actor whose image folders bound the target folder
     */
    public function __construct(
        public MediaDirectoryId $folderId,
        public MediaName $name,
        public string $uploadedFilePath,
        public ?string $comment,
        public bool $overwrite,
        public ActingUser $actor,
    ) {
    }
}
