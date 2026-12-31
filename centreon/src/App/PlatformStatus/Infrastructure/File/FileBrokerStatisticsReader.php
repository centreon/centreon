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

namespace App\PlatformStatus\Infrastructure\File;

use App\PlatformStatus\Domain\Exception\BrokerStatisticsUnavailableException;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerStatistics;
use App\PlatformStatus\Domain\Model\BrokerStatistics\MonitoredBroker;
use App\PlatformStatus\Domain\Model\BrokerStatistics\StatisticsFailureEnum;
use App\PlatformStatus\Domain\Service\BrokerStatisticsReaderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The brokers of this server publish their statistics through a named pipe of their cache directory. Gorgone brings
 * those of the other pollers back every five minutes, as files.
 */
final readonly class FileBrokerStatisticsReader implements BrokerStatisticsReaderInterface
{
    public function __construct(
        private PipeReader $pipeReader,
        private BrokerStatisticsDecoder $decoder,
        #[Autowire(env: '_CENTREON_VARLIB_')]
        private string $libraryDirectory,
        #[Autowire(env: '_CENTREON_CACHEDIR_')]
        private string $cacheDirectory,
    ) {
    }

    public function read(MonitoredBroker $broker): BrokerStatistics
    {
        $fileName = basename($broker->name);
        $path = $broker->isLocal
            ? "{$broker->cacheDirectory}/{$fileName}-stats.json"
            : "{$this->cacheDirectory}/broker-stats/{$broker->pollerId->value}/{$fileName}.json";
        $missing = $broker->isLocal ? StatisticsFailureEnum::NotPublished : StatisticsFailureEnum::NotCollected;

        if (! file_exists($path)) {
            throw new BrokerStatisticsUnavailableException($missing);
        }

        // the cache directory is a setting of the broker: it must not lead anywhere else
        $path = realpath($path);
        if ($path === false || ! $this->isInAPlatformDirectory($path) || ! is_readable($path)) {
            throw new BrokerStatisticsUnavailableException(StatisticsFailureEnum::Unreadable);
        }

        $content = filetype($path) === 'fifo' ? $this->pipeReader->read($path) : file_get_contents($path);
        if ($content === null) {
            throw new BrokerStatisticsUnavailableException($missing);
        }

        if ($content === false) {
            throw new BrokerStatisticsUnavailableException(StatisticsFailureEnum::Unreadable);
        }

        return $this->decoder->decode($content, $broker->directions);
    }

    /**
     * Broker and Engine have directories next to the one of the platform, such as /var/lib/centreon-broker.
     */
    private function isInAPlatformDirectory(string $path): bool
    {
        $library = rtrim($this->libraryDirectory, '/');

        foreach (["{$library}/", "{$library}-broker/", "{$library}-engine/", rtrim($this->cacheDirectory, '/') . '/'] as $directory) {
            if (str_starts_with($path, $directory)) {
                return true;
            }
        }

        return false;
    }
}
