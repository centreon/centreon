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

namespace App\MonitoringConfiguration\Domain\Exception;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\Shared\Domain\Exception\AggregateConflictException;

/**
 * Legacy linked the image to several folders, each holding a file of its name: renaming it would leave the other
 * folders' files behind, and moving it into a folder it is already linked to would duplicate that link.
 */
final class SharedMediaImageException extends AggregateConflictException
{
    private function __construct(MediaId $id, string $message)
    {
        parent::__construct(['id' => $id->value], $message, MediaConflictEnum::ImageSharedByFolders->value);
    }

    public static function renamed(MediaId $id): self
    {
        return new self($id, 'This image is linked to several folders: rename its files on the server, then synchronize the images.');
    }

    public static function movedIntoALinkedFolder(MediaId $id): self
    {
        return new self($id, 'This image is already linked to the target folder: delete it from this folder instead.');
    }
}
