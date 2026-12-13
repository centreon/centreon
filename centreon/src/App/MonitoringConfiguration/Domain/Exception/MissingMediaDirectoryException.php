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
use App\Shared\Domain\Exception\AggregateConflictException;

/**
 * The directory of the folder is gone from disk, or cannot be read: renaming it would lose track of its files.
 */
final class MissingMediaDirectoryException extends AggregateConflictException
{
    public function __construct(MediaDirectoryId $id)
    {
        parent::__construct(
            ['id' => $id->value],
            'The directory of this folder is missing from disk or cannot be read: synchronize the images first.',
            MediaConflictEnum::DirectoryMissing->value,
        );
    }
}
