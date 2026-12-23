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

namespace Tests\App\Upgrade\Infrastructure\Logging;

use App\Upgrade\Infrastructure\Logging\UpgradeRunIdProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class UpgradeRunIdProcessorTest extends TestCase
{
    use RestoresUpgradeRunId;

    protected function setUp(): void
    {
        $this->saveUpgradeRunId();
    }

    protected function tearDown(): void
    {
        $this->restoreUpgradeRunId();
    }

    public function testStampsTheRunAProcessAdopted(): void
    {
        UpgradeRunIdProcessor::adopt('a1b2c3');

        self::assertSame('a1b2c3', (new UpgradeRunIdProcessor())($this->record())->extra['run_id'] ?? null);
    }

    public function testStartsOneRunPerProcessAndHandsItToTheProcessesItStarts(): void
    {
        putenv(UpgradeRunIdProcessor::ENV);
        $processor = new UpgradeRunIdProcessor();

        $runId = $processor($this->record())->extra['run_id'] ?? null;

        self::assertIsString($runId);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $runId);
        self::assertSame($runId, $processor($this->record())->extra['run_id'] ?? null);
        self::assertSame($runId, getenv(UpgradeRunIdProcessor::ENV));
        self::assertSame($runId, $_SERVER[UpgradeRunIdProcessor::ENV] ?? null);
    }

    public function testStartsARunWhenTheInheritedOneIsEmpty(): void
    {
        putenv(UpgradeRunIdProcessor::ENV . '=');

        $runId = (new UpgradeRunIdProcessor())($this->record())->extra['run_id'] ?? null;

        self::assertIsString($runId);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $runId);
        self::assertSame($runId, getenv(UpgradeRunIdProcessor::ENV));
    }

    public function testAProcessStartedAfterTheAdoptionLogsUnderTheAdoptedRun(): void
    {
        $_ENV[UpgradeRunIdProcessor::ENV] = 'stale';
        UpgradeRunIdProcessor::adopt('a1b2c3');

        $process = new Process([PHP_BINARY, '-r', 'echo getenv("' . UpgradeRunIdProcessor::ENV . '");']);

        self::assertSame('a1b2c3', $process->mustRun()->getOutput());
    }

    private function record(): LogRecord
    {
        return new LogRecord(new \DateTimeImmutable(), 'upgrade', Level::Info, 'a line');
    }
}
