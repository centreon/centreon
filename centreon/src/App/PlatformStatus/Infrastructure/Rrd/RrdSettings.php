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
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Where the statistics of the engines are, and the program that reads them.
 */
final readonly class RrdSettings
{
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $configurationConnection,
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $realtimeConnection,
    ) {
    }

    public function getProgram(): string
    {
        $program = $this->configurationConnection->fetchOne("SELECT `value` FROM options WHERE `key` = 'rrdtool_path_bin'");

        return \is_string($program) && $program !== '' ? $program : 'rrdtool';
    }

    public function getEngineStatisticsDirectory(PollerId $pollerId): string
    {
        $directory = $this->realtimeConnection->fetchOne('SELECT RRDdatabase_nagios_stats_path FROM config');
        Assert::stringNotEmpty($directory, 'The directory of the engine statistics is not set');

        return rtrim($directory, '/') . "/perfmon-{$pollerId->value}";
    }
}
