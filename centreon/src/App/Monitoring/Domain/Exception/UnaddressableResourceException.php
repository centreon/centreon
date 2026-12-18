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

use App\Monitoring\Domain\Model\Resource\MonitoredResource;

/**
 * The name of a resource cannot be written in an engine command: it holds the field separator (a semicolon) or a
 * control character. Nothing was sent: a validation failure on stored data (HTTP 422).
 */
final class UnaddressableResourceException extends \RuntimeException
{
    public function __construct(MonitoredResource $resource)
    {
        $name = $resource->isHost() ? $resource->hostName : $resource->hostName . ' / ' . $resource->serviceDescription;

        parent::__construct(sprintf(
            'The engines cannot address "%s": its name holds a semicolon or a control character. Nothing was sent.',
            $name,
        ));
    }
}
