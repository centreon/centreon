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

namespace App\Reporting\Domain\Exception;

use App\Shared\Domain\Exception\AggregateNotFoundException;

/**
 * A resource to report on that is unknown or out of the acting user's access: both answer alike, so that a user
 * cannot learn what exists beyond their access.
 */
final class ReportedResourceNotFoundException extends AggregateNotFoundException
{
    public static function host(int $hostId): self
    {
        return new self(['host_id' => $hostId], 'Host not found');
    }

    public static function service(int $hostId, int $serviceId): self
    {
        return new self(['host_id' => $hostId, 'service_id' => $serviceId], 'Service not found');
    }

    public static function hostGroup(int $hostGroupId): self
    {
        return new self(['host_group_id' => $hostGroupId], 'Host group not found');
    }

    public static function serviceGroup(int $serviceGroupId): self
    {
        return new self(['service_group_id' => $serviceGroupId], 'Service group not found');
    }
}
