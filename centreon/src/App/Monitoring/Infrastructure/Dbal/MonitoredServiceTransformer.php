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

namespace App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Builds a monitored service from a row of the real-time `services` table joined to its host. An empty display
 * name is no display name.
 *
 * @phpstan-import-type ServiceRowTypeAlias from DbalMonitoredResourceRepository
 *
 * @implements TransformerInterface<ServiceRowTypeAlias, MonitoredResource>
 */
final readonly class MonitoredServiceTransformer implements TransformerInterface
{
    /**
     * @param ServiceRowTypeAlias $from
     */
    public function transform(mixed $from): MonitoredResource
    {
        return new MonitoredResource(
            id: new MonitoredResourceId((int) $from['host_id'], (int) $from['service_id']),
            hostName: $from['host_name'],
            serviceDescription: $from['description'],
            pollerId: (int) $from['instance_id'],
            serviceDisplayName: $from['display_name'] !== null && $from['display_name'] !== '' ? $from['display_name'] : null,
        );
    }
}
