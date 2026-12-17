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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryStateEnum;
use App\Shared\Domain\Exception\AggregateConflictException;

/**
 * The directory of the folder cannot be changed as asked: it is gone from disk, cannot be read, or is a link. The
 * message tells which, and what helps.
 */
final class MissingMediaDirectoryException extends AggregateConflictException
{
    public function __construct(MediaDirectoryId $id, MediaDirectoryStateEnum $state)
    {
        parent::__construct(
            ['id' => $id->value],
            match ($state) {
                MediaDirectoryStateEnum::Missing => 'The directory of this folder is missing from disk: restore it, or synchronize the images to forget the images it held.',
                MediaDirectoryStateEnum::Link => 'The directory of this folder is a link to another place: it cannot be renamed from here.',
                MediaDirectoryStateEnum::BrokenLink => 'The directory of this folder is a link that leads to no reachable directory, such as a disk not mounted: restore what it points to, or remove the link.',
                default => 'The directory of this folder cannot be read: its permissions on the server keep it from being renamed.',
            },
            MediaConflictEnum::DirectoryMissing->value,
        );
    }
}
