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

namespace App\Monitoring\Domain\Exception;

use App\Monitoring\Domain\Model\Downtime\DowntimeId;
use App\Shared\Domain\Exception\AggregateNotFoundException;

/**
 * The downtime does not exist, or is on a resource that is disabled or that the user may not see: both answer
 * alike, so that nobody learns what they may not see.
 */
final class DowntimeNotFoundException extends AggregateNotFoundException
{
    public function __construct(DowntimeId $id)
    {
        parent::__construct(['id' => $id->value], 'Downtime not found.');
    }
}
