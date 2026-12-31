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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class UpgradeWizardRunIdTest extends TestCase
{
    private const WIZARD = __DIR__ . '/../../../../../../www/install/step_upgrade';

    /**
     * @return iterable<string, array{string}>
     */
    public static function wizardRequestsThatLog(): iterable
    {
        $files = [...glob(self::WIZARD . '/*.php') ?: [], ...glob(self::WIZARD . '/process/*.php') ?: []];
        foreach ($files as $file) {
            if (preg_match('/LoggerUpgrade::|getUpgradeTargetVersion\(|runDatabaseMigrations\(/', (string) file_get_contents($file)) === 1) {
                yield basename(dirname($file)) . '/' . basename($file) => [$file];
            }
        }
    }

    #[DataProvider('wizardRequestsThatLog')]
    public function testAWizardRequestThatLogsDoesItUnderTheRunOfTheWizard(string $file): void
    {
        $code = (string) file_get_contents($file);
        $adoption = $this->offset('/adoptUpgradeRunId\(\);/', $code);
        $firstLog = $this->offset('/LoggerUpgrade::|getUpgradeTargetVersion\(|runDatabaseMigrations\(/', $code);
        $sessionStart = $this->offset('/session_start\(\);/', $code);

        self::assertIsInt($adoption);
        self::assertIsInt($sessionStart);
        self::assertGreaterThan($sessionStart, $adoption, 'The run is read from the session');
        self::assertIsInt($firstLog);
        self::assertLessThan($firstLog, $adoption);
    }

    public function testTheWizardStartsItsRunAtItsFirstStepAndKeepsItUntilTheUpdateEnds(): void
    {
        self::assertStringContainsString('$_SESSION[\'UPGRADE_RUN_ID\'] ??= ', (string) file_get_contents(self::WIZARD . '/step1.php'));
        $lastStep = (string) file_get_contents(self::WIZARD . '/process/process_step5.php');
        $failure = $this->offset('/\} catch \(Throwable/', $lastStep);
        $end = $this->offset('/^session_destroy\(\);/m', $lastStep);
        self::assertIsInt($failure);
        self::assertIsInt($end);
        self::assertGreaterThan($failure, $end, 'A failed update keeps its run');
    }

    public function testAWizardRequestLogsUnderTheRunOfItsSession(): void
    {
        $logDirectory = sys_get_temp_dir() . '/wizard-run-id-' . bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        $filesystem->mkdir($logDirectory);

        try {
            $code = sprintf(
                "define('_CENTREON_LOG_', %s); \$_SESSION = ['UPGRADE_RUN_ID' => 'run-of-the-wizard']; include 'www/install/steps/functions.php'; "
                . "adoptUpgradeRunId(); %s::create()->info('26.12.0', 'a wizard step'); echo getenv('%s');",
                var_export($logDirectory, true),
                LoggerUpgrade::class,
                UpgradeRunIdProcessor::ENV,
            );
            $adopted = (new Process([PHP_BINARY, '-r', $code], dirname(__DIR__, 6), [UpgradeRunIdProcessor::ENV => false]))->mustRun()->getOutput();
            $logged = '';
            foreach (glob($logDirectory . '/*.upgrade.log') ?: [] as $log) {
                $logged .= (string) file_get_contents($log);
            }

            self::assertSame('run-of-the-wizard', $adopted);
            self::assertStringContainsString('"run_id":"run-of-the-wizard"', $logged);
        } finally {
            $filesystem->remove($logDirectory);
        }
    }

    public function testAWizardResumedPastItsFirstStepStartsItsRunAndKeepsItInTheSession(): void
    {
        $code = sprintf(
            "\$_SESSION = []; include 'www/install/steps/functions.php'; adoptUpgradeRunId(); \$first = \$_SESSION['UPGRADE_RUN_ID'] ?? '';"
            . " putenv('%1\$s'); adoptUpgradeRunId(); echo \$first, '|', \$_SESSION['UPGRADE_RUN_ID'], '|', getenv('%1\$s');",
            UpgradeRunIdProcessor::ENV,
        );
        $output = (new Process([PHP_BINARY, '-r', $code], dirname(__DIR__, 6), [UpgradeRunIdProcessor::ENV => false]))->mustRun()->getOutput();

        [$first, $session, $adopted] = explode('|', $output);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $first);
        self::assertSame($first, $session, 'The next request of the wizard keeps the run');
        self::assertSame($first, $adopted);
    }

    /**
     * In bytes, as PREG_OFFSET_CAPTURE gives them: comparable with each other whatever the encoding.
     */
    private function offset(string $pattern, string $code): ?int
    {
        return preg_match($pattern, $code, $matches, PREG_OFFSET_CAPTURE) === 1 ? $matches[0][1] : null;
    }
}
