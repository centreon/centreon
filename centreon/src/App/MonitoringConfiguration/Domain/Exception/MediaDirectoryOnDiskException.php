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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\Shared\Domain\Exception\AggregateConflictException;

/**
 * The media root holds a directory of that name that no folder registers: a synchronization registers it with its
 * images, rather than a new folder taking it over.
 */
final class MediaDirectoryOnDiskException extends AggregateConflictException
{
    /**
     * @param string $criterion the input field the name was read from, so that it answers as an invalid field
     */
    public function __construct(MediaDirectory $directory, string $criterion = 'name')
    {
        parent::__construct(
            [$criterion => $directory->value],
            sprintf('A directory named "%s" already exists on disk: synchronize the images first.', $directory->value),
            MediaConflictEnum::DirectoryOnDisk->value,
        );
    }
}
