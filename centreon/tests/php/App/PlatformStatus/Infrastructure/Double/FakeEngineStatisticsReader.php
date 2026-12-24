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

namespace Tests\App\PlatformStatus\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineChart;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineChartEnum;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineMetricEnum;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineSeries;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineStatistics;
use App\PlatformStatus\Domain\Model\EngineStatistics\StatisticsPeriod;
use App\PlatformStatus\Domain\Service\EngineStatisticsReaderInterface;
use App\Shared\Domain\Collection;

/**
 * Measured the number of hosts that are up at both ends of the period.
 */
final class FakeEngineStatisticsReader implements EngineStatisticsReaderInterface
{
    public function read(PollerId $pollerId, StatisticsPeriod $period): EngineStatistics
    {
        $series = new Collection([new EngineSeries(EngineMetricEnum::Up, [3.0, null])], EngineSeries::class);

        return new EngineStatistics(
            [$period->start, $period->end],
            new Collection([new EngineChart(EngineChartEnum::HostStatuses, $series)], EngineChart::class),
        );
    }
}
