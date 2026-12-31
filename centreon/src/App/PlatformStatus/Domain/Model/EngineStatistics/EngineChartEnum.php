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

namespace App\PlatformStatus\Domain\Model\EngineStatistics;

/**
 * What an engine tells about its own activity.
 */
enum EngineChartEnum: string
{
    case HostCheckLatency = 'host_check_latency';
    case ServiceCheckLatency = 'service_check_latency';
    case HostCheckExecutionTime = 'host_check_execution_time';
    case ServiceCheckExecutionTime = 'service_check_execution_time';
    case HostsChecked = 'hosts_checked';
    case ServicesChecked = 'services_checked';
    case HostStatuses = 'host_statuses';
    case ServiceStatuses = 'service_statuses';
    case CommandBuffer = 'command_buffer';

    /**
     * @return list<EngineMetricEnum>
     */
    public function metrics(): array
    {
        return match ($this) {
            self::HostCheckLatency,
            self::ServiceCheckLatency,
            self::HostCheckExecutionTime,
            self::ServiceCheckExecutionTime => [EngineMetricEnum::Minimum, EngineMetricEnum::Maximum, EngineMetricEnum::Average],
            self::HostsChecked,
            self::ServicesChecked => [EngineMetricEnum::LastMinute, EngineMetricEnum::Last5Minutes, EngineMetricEnum::Last15Minutes, EngineMetricEnum::LastHour],
            self::HostStatuses => [EngineMetricEnum::Up, EngineMetricEnum::Down, EngineMetricEnum::Unreachable],
            self::ServiceStatuses => [EngineMetricEnum::Ok, EngineMetricEnum::Warning, EngineMetricEnum::Critical, EngineMetricEnum::Unknown],
            self::CommandBuffer => [EngineMetricEnum::InUse, EngineMetricEnum::MaximumUsed, EngineMetricEnum::TotalAvailable],
        };
    }
}
