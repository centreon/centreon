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

namespace Tests\App\PlatformStatus\Infrastructure\File;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\PlatformStatus\Domain\Exception\BrokerStatisticsUnavailableException;
use App\PlatformStatus\Domain\Model\BrokerStatistics\MonitoredBroker;
use App\PlatformStatus\Domain\Model\BrokerStatistics\StatisticsFailureEnum;
use App\PlatformStatus\Infrastructure\File\BrokerStatisticsDecoder;
use App\PlatformStatus\Infrastructure\File\FileBrokerStatisticsReader;
use App\PlatformStatus\Infrastructure\File\PipeReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Process\Process;

final class FileBrokerStatisticsReaderTest extends TestCase
{
    private const JSON = '{"now": 1798105072, "version": "26.10.1"}';

    private string $directory;

    private LockFactory $lockFactory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/broker-statistics-' . bin2hex(random_bytes(6));
        // as on a platform: the brokers write next to the directory of the platform
        (new Filesystem())->mkdir(["{$this->directory}/lib/centreon", "{$this->directory}/lib/centreon-broker", "{$this->directory}/cache/broker-stats/7", "{$this->directory}/elsewhere"]);
        $this->directory = (string) realpath($this->directory);
        $this->lockFactory = new LockFactory(new InMemoryStore());
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testItReadsTheWholePipeOfALocalBroker(): void
    {
        // larger than what a pipe holds at once
        $json = json_encode(['now' => 1798105072, 'version' => '26.10.1', 'padding' => str_repeat('x', 300_000)], flags: \JSON_THROW_ON_ERROR);
        file_put_contents("{$this->directory}/content", $json);
        $broker = $this->broker();
        $pipe = $this->pipeOf($broker);
        $writer = new Process(['sh', '-c', 'sleep 0.2; cat "$1" > "$2"', 'sh', "{$this->directory}/content", $pipe]);
        $writer->start();

        $statistics = $this->reader()->read($broker);

        self::assertSame('26.10.1', $statistics->version);
        self::assertSame(0, $writer->wait(), 'the broker could write to the end');
    }

    public function testItDoesNotWaitForABrokerThatIsStopped(): void
    {
        $broker = $this->broker();
        $this->pipeOf($broker);
        $start = microtime(true);

        $this->assertFails(StatisticsFailureEnum::NotPublished, $broker);

        self::assertLessThan(4, microtime(true) - $start);
    }

    /**
     * Closing the pipe halfway would make the broker stop publishing its statistics.
     */
    public function testItWaitsForABrokerThatPausesWhileItWrites(): void
    {
        $broker = $this->broker();
        $pipe = $this->pipeOf($broker);
        [$start, $end] = mb_str_split(self::JSON, 30);
        $writer = new Process(['sh', '-c', '{ printf %s "$1"; sleep 2.5; printf %s "$2"; } > "$3"', 'sh', $start, $end, $pipe]);
        $writer->start();

        self::assertSame('26.10.1', $this->reader()->read($broker)->version);
        self::assertSame(0, $writer->wait());
    }

    public function testItDoesNotWaitForeverForABrokerThatFreezesWhileItWrites(): void
    {
        $broker = $this->broker();
        $writer = new Process(['sh', '-c', '{ printf %s "{"; sleep 8; } > "$1"', 'sh', $this->pipeOf($broker)]);
        $writer->start();

        $start = microtime(true);

        $this->assertFails(StatisticsFailureEnum::Unreadable, $broker, secondsBetweenChunks: 1);

        self::assertLessThan(5, microtime(true) - $start);
        $writer->stop(0);
    }

    public function testItLeavesThePipeToTheOneAlreadyReadingIt(): void
    {
        $broker = $this->broker();
        $pipe = $this->pipeOf($broker);
        $lock = $this->lockFactory->createLock('broker-statistics-' . hash('xxh128', $pipe));
        self::assertTrue($lock->acquire());
        $writer = new Process(['sh', '-c', 'echo "$1" > "$2"', 'sh', self::JSON, $pipe]);
        $writer->start();

        $this->assertFails(StatisticsFailureEnum::NotPublished, $broker);

        self::assertTrue($writer->isRunning(), 'nobody read the pipe');
        $writer->stop(0);
        $lock->release();
    }

    public function testItTellsThatALocalBrokerPublishesNothing(): void
    {
        $this->assertFails(StatisticsFailureEnum::NotPublished, $this->broker());
    }

    public function testItReadsTheFileBroughtBackFromAPoller(): void
    {
        file_put_contents("{$this->directory}/cache/broker-stats/7/poller-module.json", self::JSON);

        self::assertSame('26.10.1', $this->reader()->read($this->broker(name: 'poller-module', isLocal: false))->version);
    }

    public function testItTellsThatNothingWasBroughtBackFromAPoller(): void
    {
        $this->assertFails(StatisticsFailureEnum::NotCollected, $this->broker(name: 'poller-module', isLocal: false));
    }

    public function testItReadsNothingOutOfThePlatformDirectories(): void
    {
        file_put_contents("{$this->directory}/elsewhere/broker-stats.json", self::JSON);

        $this->assertFails(StatisticsFailureEnum::Unreadable, $this->broker(cacheDirectory: "{$this->directory}/elsewhere"));
        $this->assertFails(StatisticsFailureEnum::Unreadable, $this->broker(cacheDirectory: "{$this->directory}/lib/centreon-broker/../../elsewhere"));

        symlink("{$this->directory}/elsewhere/broker-stats.json", "{$this->directory}/lib/centreon-broker/broker-stats.json");
        $this->assertFails(StatisticsFailureEnum::Unreadable, $this->broker());
    }

    public function testItReadsTheDirectoryOfEngineButNoOtherWithANameLikeOurs(): void
    {
        (new Filesystem())->mkdir(["{$this->directory}/lib/centreon-engine", "{$this->directory}/lib/centreon-broker-other"]);
        foreach (['engine', 'broker-other'] as $name) {
            file_put_contents("{$this->directory}/lib/centreon-{$name}/broker-stats.json", self::JSON);
        }

        self::assertSame('26.10.1', $this->reader()->read($this->broker(cacheDirectory: "{$this->directory}/lib/centreon-engine"))->version);
        $this->assertFails(StatisticsFailureEnum::Unreadable, $this->broker(cacheDirectory: "{$this->directory}/lib/centreon-broker-other"));
    }

    public function testTheNameOfABrokerCannotLeadToAnotherDirectory(): void
    {
        file_put_contents("{$this->directory}/cache/broker-stats/secret.json", self::JSON);

        $this->assertFails(StatisticsFailureEnum::NotCollected, $this->broker(name: '../secret', isLocal: false));
    }

    private function assertFails(StatisticsFailureEnum $failure, MonitoredBroker $broker, int $secondsBetweenChunks = 10): void
    {
        try {
            $this->reader($secondsBetweenChunks)->read($broker);
        } catch (BrokerStatisticsUnavailableException $exception) {
            self::assertSame($failure, $exception->failure);

            return;
        }

        self::fail('The statistics were read.');
    }

    private function broker(string $name = 'broker', ?string $cacheDirectory = null, bool $isLocal = true): MonitoredBroker
    {
        return new MonitoredBroker(new PollerId(7), $name, $cacheDirectory ?? "{$this->directory}/lib/centreon-broker", $isLocal);
    }

    private function pipeOf(MonitoredBroker $broker): string
    {
        $pipe = "{$broker->cacheDirectory}/{$broker->name}-stats.json";
        self::assertTrue(posix_mkfifo($pipe, 0o600));

        return $pipe;
    }

    private function reader(int $secondsBetweenChunks = 10): FileBrokerStatisticsReader
    {
        return new FileBrokerStatisticsReader(
            new PipeReader($this->lockFactory, $secondsBetweenChunks),
            new BrokerStatisticsDecoder(),
            "{$this->directory}/lib/centreon/",
            "{$this->directory}/cache",
        );
    }
}
