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

namespace Tests\App\Upgrade\Infrastructure\Legacy;

use Adaptation\Log\LoggerUpgrade;
use App\Upgrade\Infrastructure\Logging\UpgradeRunIdProcessor;
use CentreonLegacy\Core\Migration\MigrationLauncher;
use CentreonLegacy\Core\Process\PhpConsole;
use PHPUnit\Framework\TestCase;
use Tests\App\Upgrade\Infrastructure\Logging\RestoresUpgradeRunId;

/**
 * Spawns the new kernel console, which refuses the module name before reaching the database.
 */
final class MigrationLauncherRunIdTest extends TestCase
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

    public function testStartsTheRunBeforeTheConsoleSoThatBothLogUnderIt(): void
    {
        putenv(UpgradeRunIdProcessor::ENV);
        unset($_ENV[UpgradeRunIdProcessor::ENV], $_SERVER[UpgradeRunIdProcessor::ENV]);
        $logFile = LoggerUpgrade::logFile();
        $offset = is_file($logFile) ? (int) filesize($logFile) : 0;

        try {
            (new MigrationLauncher())->migrate('not.a.module');
            self::fail('Expected the console to refuse the module name');
        } catch (\RuntimeException) {
        }

        $lines = array_values(array_filter(explode("\n", (string) file_get_contents($logFile, offset: $offset))));
        $runId = getenv(UpgradeRunIdProcessor::ENV);
        self::assertIsString($runId);
        self::assertStringContainsString('Running the migrations of the "not.a.module" module', $lines[0] ?? '');
        foreach ($lines as $line) {
            self::assertStringContainsString('"run_id":"' . $runId . '"', $line);
        }

        $child = PhpConsole::process(['-r', 'echo getenv("' . UpgradeRunIdProcessor::ENV . '");']);
        $child->mustRun();
        self::assertSame($runId, $child->getOutput(), 'The console started next inherits the run');
    }
}
