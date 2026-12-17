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

/**
 * The targets of a downtime expand to more hosts and services than one request may schedule. Nothing was sent: a
 * validation failure (HTTP 422).
 */
final class TooManyDowntimeTargetsException extends \RuntimeException
{
    public function __construct(int $limit)
    {
        parent::__construct(sprintf(
            'The targets expand to more than the %d hosts and services a request may schedule a downtime on. Nothing was sent.',
            $limit,
        ));
    }
}
