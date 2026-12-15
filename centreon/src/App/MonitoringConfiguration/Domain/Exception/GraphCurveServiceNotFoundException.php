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

use App\Shared\Domain\Exception\AggregateNotFoundException;

/**
 * The service a curve is restricted to is not a service of that host, or the user cannot see it. Reported against
 * the `service` field when it comes from the payload.
 */
final class GraphCurveServiceNotFoundException extends AggregateNotFoundException
{
    public function __construct(int $hostId, int $serviceId)
    {
        parent::__construct(
            ['service' => ['host_id' => $hostId, 'service_id' => $serviceId]],
            'The service does not exist on this host, or you are not allowed to access it.',
        );
    }
}
