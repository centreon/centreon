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

namespace App\PlatformStatus\Infrastructure\Rrd;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineChart;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineChartEnum;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineMetricEnum;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineSeries;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineStatistics;
use App\PlatformStatus\Domain\Model\EngineStatistics\StatisticsPeriod;
use App\PlatformStatus\Domain\Service\EngineStatisticsReaderInterface;
use App\Shared\Domain\Collection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Gorgone measures the activity of each engine every five minutes, into RRD files.
 *
 * The time, then the value of each metric:
 *
 * @phpstan-type ExportedRowTypeAlias non-empty-array<int, string|float|int|null>
 */
final readonly class RrdEngineStatisticsReader implements EngineStatisticsReaderInterface
{
    /** As many points as a chart can show. */
    private const MAXIMUM_POINTS = 400;
    private const TIMEOUT_IN_SECONDS = 30;

    public function __construct(
        private RrdSettings $settings,
        private LoggerInterface $logger,
    ) {
    }

    public function read(PollerId $pollerId, StatisticsPeriod $period): EngineStatistics
    {
        $directory = $this->settings->getEngineStatisticsDirectory($pollerId);
        $charts = array_values(array_filter(
            EngineChartEnum::cases(),
            fn (EngineChartEnum $chart): bool => is_file("{$directory}/{$this->fileOf($chart)}"),
        ));
        if ($charts === []) {
            return new EngineStatistics([], new Collection([], EngineChart::class));
        }

        try {
            $rows = $this->export($directory, $charts, $period);
        } catch (ProcessFailedException $exception) {
            // a file that cannot be read must not hide the others
            $charts = $this->readableAmong($charts, $directory, $period);
            if ($charts === []) {
                throw $exception;
            }
            $rows = $this->export($directory, $charts, $period);
        }

        $engineCharts = [];
        // the first column is the time
        $column = 1;
        foreach ($charts as $chart) {
            $series = [];
            foreach ($chart->metrics() as $metric) {
                $series[] = new EngineSeries(
                    $metric,
                    array_map(static fn (array $row): ?float => isset($row[$column]) ? (float) $row[$column] : null, $rows),
                );
                $column++;
            }
            $engineCharts[] = new EngineChart($chart, new Collection($series, EngineSeries::class));
        }

        return new EngineStatistics(
            array_map(static fn (array $row): \DateTimeImmutable => new \DateTimeImmutable('@' . (int) $row[0]), $rows),
            new Collection($engineCharts, EngineChart::class),
        );
    }

    /**
     * @param non-empty-list<EngineChartEnum> $charts
     *
     * @return list<EngineChartEnum>
     */
    private function readableAmong(array $charts, string $directory, StatisticsPeriod $period): array
    {
        return array_values(array_filter($charts, function (EngineChartEnum $chart) use ($directory, $period): bool {
            try {
                $this->export($directory, [$chart], $period);
            } catch (ProcessFailedException $exception) {
                $this->logger->error('Unable to read a file of engine statistics', [
                    'file' => "{$directory}/{$this->fileOf($chart)}",
                    'error' => $exception->getProcess()->getErrorOutput(),
                ]);

                return false;
            }

            return true;
        }));
    }

    /**
     * Every metric in one run, so that they share the same times.
     *
     * @param non-empty-list<EngineChartEnum> $charts
     *
     * @return list<ExportedRowTypeAlias>
     */
    private function export(string $directory, array $charts, StatisticsPeriod $period): array
    {
        $definitions = [];
        $exports = [];
        foreach ($charts as $chart) {
            // a colon separates the parts of a definition
            $file = str_replace(':', '\\:', "{$directory}/{$this->fileOf($chart)}");
            foreach ($chart->metrics() as $metric) {
                $variable = 'v' . \count($definitions);
                $definitions[] = "DEF:{$variable}={$file}:{$this->dataSourceOf($metric)}:AVERAGE";
                $exports[] = "XPORT:{$variable}";
            }
        }

        $process = new Process(
            [
                $this->settings->getProgram(),
                'xport',
                '--json',
                '--showtime',
                '--maxrows',
                (string) self::MAXIMUM_POINTS,
                '--start',
                (string) $period->start->getTimestamp(),
                '--end',
                (string) $period->end->getTimestamp(),
                ...$definitions,
                ...$exports,
            ],
            // the decimal separator of JSON, whatever the language of the server
            env: ['LC_ALL' => 'C'],
            timeout: self::TIMEOUT_IN_SECONDS,
        );
        $process->mustRun();

        /** @var array{data: list<ExportedRowTypeAlias>} $exported */
        $exported = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        return $exported['data'];
    }

    private function fileOf(EngineChartEnum $chart): string
    {
        return match ($chart) {
            EngineChartEnum::HostCheckLatency => 'nagios_active_host_latency.rrd',
            EngineChartEnum::ServiceCheckLatency => 'nagios_active_service_latency.rrd',
            EngineChartEnum::HostCheckExecutionTime => 'nagios_active_host_execution.rrd',
            EngineChartEnum::ServiceCheckExecutionTime => 'nagios_active_service_execution.rrd',
            EngineChartEnum::HostsChecked => 'nagios_active_host_last.rrd',
            EngineChartEnum::ServicesChecked => 'nagios_active_service_last.rrd',
            EngineChartEnum::HostStatuses => 'nagios_hosts_states.rrd',
            EngineChartEnum::ServiceStatuses => 'nagios_services_states.rrd',
            EngineChartEnum::CommandBuffer => 'nagios_cmd_buffer.rrd',
        };
    }

    private function dataSourceOf(EngineMetricEnum $metric): string
    {
        return match ($metric) {
            EngineMetricEnum::Minimum => 'Min',
            EngineMetricEnum::Maximum => 'Max',
            EngineMetricEnum::Average => 'Average',
            EngineMetricEnum::LastMinute => 'Last_Min',
            EngineMetricEnum::Last5Minutes => 'Last_5_Min',
            EngineMetricEnum::Last15Minutes => 'Last_15_Min',
            EngineMetricEnum::LastHour => 'Last_Hour',
            EngineMetricEnum::Up => 'Up',
            EngineMetricEnum::Down => 'Down',
            EngineMetricEnum::Unreachable => 'Unreach',
            EngineMetricEnum::Ok => 'Ok',
            EngineMetricEnum::Warning => 'Warn',
            EngineMetricEnum::Critical => 'Crit',
            EngineMetricEnum::Unknown => 'Unk',
            EngineMetricEnum::InUse => 'In_Use',
            EngineMetricEnum::MaximumUsed => 'Max_Used',
            EngineMetricEnum::TotalAvailable => 'Total_Available',
        };
    }
}
