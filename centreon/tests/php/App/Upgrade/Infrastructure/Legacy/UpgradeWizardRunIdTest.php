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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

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
        self::assertStringContainsString('session_destroy();', (string) file_get_contents(self::WIZARD . '/process/process_step5.php'));
    }

    /**
     * In bytes, as PREG_OFFSET_CAPTURE gives them: comparable with each other whatever the encoding.
     */
    private function offset(string $pattern, string $code): ?int
    {
        return preg_match($pattern, $code, $matches, PREG_OFFSET_CAPTURE) === 1 ? $matches[0][1] : null;
    }
}
