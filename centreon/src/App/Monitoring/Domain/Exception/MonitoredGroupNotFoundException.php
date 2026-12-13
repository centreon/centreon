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

use App\Monitoring\Domain\Model\Resource\MonitoredGroupTypeEnum;
use App\Shared\Domain\Exception\AggregateNotFoundException;

/**
 * Some of the host groups, service groups or pollers a downtime targets are unknown, out of the user's scope, or
 * hold no enabled resource the user may see: all answer alike. The criteria name the targets that failed, as the
 * request names them, so that the answer points at that field.
 */
final class MonitoredGroupNotFoundException extends AggregateNotFoundException
{
    public function __construct(MonitoredGroupTypeEnum $type)
    {
        parent::__construct([$this->targets($type) => true], self::messageFor($type));
    }

    public static function messageFor(MonitoredGroupTypeEnum $type): string
    {
        return match ($type) {
            MonitoredGroupTypeEnum::HostGroup => 'One or more host groups do not exist, are not accessible, or hold no accessible host.',
            MonitoredGroupTypeEnum::ServiceGroup => 'One or more service groups do not exist, are not accessible, or hold no accessible service.',
            MonitoredGroupTypeEnum::Poller => 'One or more pollers do not exist, are not accessible, or monitor no accessible host.',
        };
    }

    /**
     * @return 'hostGroupIds'|'serviceGroupIds'|'pollerIds'
     */
    private function targets(MonitoredGroupTypeEnum $type): string
    {
        return match ($type) {
            MonitoredGroupTypeEnum::HostGroup => 'hostGroupIds',
            MonitoredGroupTypeEnum::ServiceGroup => 'serviceGroupIds',
            MonitoredGroupTypeEnum::Poller => 'pollerIds',
        };
    }
}
