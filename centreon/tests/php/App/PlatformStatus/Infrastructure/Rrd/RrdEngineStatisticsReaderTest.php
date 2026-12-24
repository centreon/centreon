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

namespace Tests\App\PlatformStatus\Infrastructure\Rrd;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineChartEnum;
use App\PlatformStatus\Domain\Model\EngineStatistics\EngineStatistics;
use App\PlatformStatus\Domain\Model\EngineStatistics\StatisticsPeriod;
use App\PlatformStatus\Domain\Service\EngineStatisticsReaderInterface;
use App\PlatformStatus\Infrastructure\Rrd\RrdEngineStatisticsReader;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ProcessFailedException;

/**
 * Runs a program that writes its arguments down and answers as rrdtool does.
 */
final class RrdEngineStatisticsReaderTest extends KernelTestCase
{
    private const START = 1791194400;

    /** What `rrdtool xport --json --showtime` gives, the indentation and the exponents included. */
    private const EXPORT = <<<'JSON_WRAP'
        { "about": "RRDtool graph JSON output",
          "meta": {
            "start": 1791194400,
            "end": 1791195000,
            "step": 300,
            "legend": ["", "", "", "", "", ""]
             },
          "data": [
            [ "1791194400",2.0000000000e+00, 1.0000000000e+00, null, 2.1103658304e-01, 4.7021779317e-01, 3.0000000000e-01 ],
            [ "1791194700",null, null, null, null, null, null ]
          ]
        }
        JSON_WRAP;

    private string $directory;

    protected function setUp(): void
    {
        // a colon separates the parts of a definition of rrdtool
        $this->directory = sys_get_temp_dir() . '/engine-statistics:' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir("{$this->directory}/perfmon-7");

        /** @var Connection $configuration */
        $configuration = self::getContainer()->get('doctrine.dbal.default_connection');
        $configuration->delete('options', ['`key`' => 'rrdtool_path_bin']);
        $configuration->insert('options', ['`key`' => 'rrdtool_path_bin', '`value`' => "{$this->directory}/rrdtool"]);

        /** @var Connection $realtime */
        $realtime = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $realtime->executeStatement('DELETE FROM config');
        $realtime->insert('config', ['RRDdatabase_nagios_stats_path' => "{$this->directory}/"]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
        parent::tearDown();
    }

    public function testItReadsEachMetricOfTheChartsThatHaveMeasures(): void
    {
        $this->installRrdtool('cat "$(dirname "$0")/export.json"');
        $this->measure('nagios_hosts_states.rrd', 'nagios_active_host_latency.rrd');

        $statistics = $this->read();

        self::assertSame(
            [self::START, self::START + 300],
            array_map(static fn (\DateTimeImmutable $time): int => $time->getTimestamp(), $statistics->times),
        );
        $charts = [];
        foreach ($statistics->charts as $chart) {
            foreach ($chart->series as $series) {
                $charts[$chart->name->value][$series->metric->value] = $series->values;
            }
        }
        self::assertSame([
            'host_check_latency' => ['min' => [2.0, null], 'max' => [1.0, null], 'average' => [null, null]],
            'host_statuses' => ['up' => [0.21103658304, null], 'down' => [0.47021779317, null], 'unreachable' => [0.3, null]],
        ], $charts);

        $directory = str_replace(':', '\\:', "{$this->directory}/perfmon-7");
        self::assertSame([
            'xport', '--json', '--showtime', '--maxrows', '400', '--start', '1791194400', '--end', '1791195000',
            "DEF:v0={$directory}/nagios_active_host_latency.rrd:Min:AVERAGE",
            "DEF:v1={$directory}/nagios_active_host_latency.rrd:Max:AVERAGE",
            "DEF:v2={$directory}/nagios_active_host_latency.rrd:Average:AVERAGE",
            "DEF:v3={$directory}/nagios_hosts_states.rrd:Up:AVERAGE",
            "DEF:v4={$directory}/nagios_hosts_states.rrd:Down:AVERAGE",
            "DEF:v5={$directory}/nagios_hosts_states.rrd:Unreach:AVERAGE",
            'XPORT:v0', 'XPORT:v1', 'XPORT:v2', 'XPORT:v3', 'XPORT:v4', 'XPORT:v5',
        ], file("{$this->directory}/arguments", \FILE_IGNORE_NEW_LINES));
    }

    /**
     * The files and the names of the metrics, as gorgone creates them.
     */
    public function testItKnowsTheFileOfEveryChart(): void
    {
        $this->installRrdtool('echo \'{"data": []}\'');
        $files = [
            'nagios_active_host_latency.rrd' => ['Min', 'Max', 'Average'],
            'nagios_active_service_latency.rrd' => ['Min', 'Max', 'Average'],
            'nagios_active_host_execution.rrd' => ['Min', 'Max', 'Average'],
            'nagios_active_service_execution.rrd' => ['Min', 'Max', 'Average'],
            'nagios_active_host_last.rrd' => ['Last_Min', 'Last_5_Min', 'Last_15_Min', 'Last_Hour'],
            'nagios_active_service_last.rrd' => ['Last_Min', 'Last_5_Min', 'Last_15_Min', 'Last_Hour'],
            'nagios_hosts_states.rrd' => ['Up', 'Down', 'Unreach'],
            'nagios_services_states.rrd' => ['Ok', 'Warn', 'Crit', 'Unk'],
            'nagios_cmd_buffer.rrd' => ['In_Use', 'Max_Used', 'Total_Available'],
        ];
        $this->measure(...array_keys($files));

        self::assertCount(\count(EngineChartEnum::cases()), $this->read()->charts);

        preg_match_all('#^DEF:v\d+=.*/([a-z_]+\.rrd):(\w+):AVERAGE$#m', (string) file_get_contents("{$this->directory}/arguments"), $definitions, \PREG_SET_ORDER);
        $read = [];
        foreach ($definitions as [, $file, $metric]) {
            $read[$file][] = $metric;
        }
        self::assertSame($files, $read);
    }

    public function testItTellsThatNothingWasMeasuredWithoutRunningRrdtool(): void
    {
        $this->installRrdtool('exit 1');

        $statistics = $this->read();

        self::assertSame([], $statistics->times);
        self::assertCount(0, $statistics->charts);
        self::assertFileDoesNotExist("{$this->directory}/arguments");
    }

    public function testAFileThatCannotBeReadDoesNotHideTheOthers(): void
    {
        $this->installRrdtool('case "$*" in *latency*) echo "ERROR: broken file" >&2; exit 1;; esac; echo \'{"data": [["1791194400", 40, 2, 1]]}\'');
        $this->measure('nagios_hosts_states.rrd', 'nagios_active_host_latency.rrd');

        $charts = iterator_to_array($this->read()->charts);

        self::assertCount(1, $charts);
        self::assertSame(EngineChartEnum::HostStatuses, $charts[0]->name);
        self::assertSame([40.0], iterator_to_array($charts[0]->series)[0]->values);
    }

    public function testItFailsWhenRrdtoolDoes(): void
    {
        $this->installRrdtool('echo "ERROR: broken file" >&2; exit 1');
        $this->measure('nagios_hosts_states.rrd');

        $this->expectException(ProcessFailedException::class);
        $this->read();
    }

    private function installRrdtool(string $command): void
    {
        file_put_contents("{$this->directory}/export.json", self::EXPORT);
        file_put_contents("{$this->directory}/rrdtool", "#!/bin/sh\nprintf '%s\\n' \"\$@\" > \"$(dirname \"\$0\")/arguments\"\n{$command}\n");
        chmod("{$this->directory}/rrdtool", 0o755);
    }

    private function measure(string ...$files): void
    {
        foreach ($files as $file) {
            touch("{$this->directory}/perfmon-7/{$file}");
        }
    }

    private function read(): EngineStatistics
    {
        $reader = self::getContainer()->get(EngineStatisticsReaderInterface::class);
        self::assertInstanceOf(RrdEngineStatisticsReader::class, $reader);

        return $reader->read(new PollerId(7), new StatisticsPeriod(
            new \DateTimeImmutable('@' . self::START),
            new \DateTimeImmutable('@' . (self::START + 600)),
        ));
    }
}
