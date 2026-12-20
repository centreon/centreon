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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\Shared\Domain\Exception\AggregateAlreadyExistsException;

/**
 * The target folder already holds a file of that name, registered or not.
 */
final class MediaAlreadyExistsException extends AggregateAlreadyExistsException
{
    public function __construct(MediaName $name)
    {
        parent::__construct(
            ['name' => $name->value],
            sprintf('An image named "%s" already exists in this folder.', $name->value),
            MediaConflictEnum::ImageNameTaken->value,
        );
    }
}
