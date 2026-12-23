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

namespace App\Security\Domain\Aggregate;

/**
 * What a resource access lists: the resources it opens, the hosts it takes out of the host groups, and the filters that
 * narrow what it opens.
 */
enum ResourceAccessTargetTypeEnum: string
{
    case Host = 'hosts';
    case HostGroup = 'host_groups';
    case ExcludedHost = 'excluded_hosts';
    case ServiceGroup = 'service_groups';
    case MetaService = 'meta_services';
    case ImageFolder = 'image_folders';
    case Poller = 'pollers';
    case HostCategory = 'host_categories';
    case ServiceCategory = 'service_categories';

    /**
     * Whether a resource access can open all of them, those created later included, rather than list some.
     */
    public function canBeIncludedAsAWhole(): bool
    {
        return in_array($this, [self::Host, self::HostGroup, self::ServiceGroup, self::ImageFolder], true);
    }
}
