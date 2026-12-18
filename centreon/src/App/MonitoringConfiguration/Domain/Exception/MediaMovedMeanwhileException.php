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
 * Another write moved the image between the look-up of its folder and the lock of that folder: nothing was
 * changed, and the same request succeeds once the client has the image's new folder.
 */
final class MediaMovedMeanwhileException extends AggregateConflictException
{
    public function __construct(MediaId $id)
    {
        parent::__construct(
            ['id' => $id->value],
            'The image was moved meanwhile: reload and try again.',
            MediaConflictEnum::ImageMovedMeanwhile->value,
        );
    }
}
