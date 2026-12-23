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
use App\Shared\Infrastructure\Symfony\Kernel;
use App\Upgrade\Infrastructure\Logging\UpgradeRunIdProcessor;
use CentreonLegacy\Core\Migration\MigrationLauncher;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Tests\App\Upgrade\Infrastructure\Logging\RestoresUpgradeRunId;

/**
 * Spawns the new kernel console: needs its configuration and the database.
 * Under tests/php/App for its Infrastructure suite, the one with a database.
 */
final class MigrationLauncherIntegrationTest extends TestCase
{
    use RestoresUpgradeRunId;
    private const string MODULE = 'centreon-launcher-fixture';

    private string $moduleDirectory;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->saveUpgradeRunId();
        // A module shipping a migration, where the console looks for modules.
        $this->moduleDirectory = \dirname(__DIR__, 6) . '/www/modules/' . self::MODULE;
        (new Filesystem())->mirror(__DIR__ . '/../Doctrine/Fixtures/modules/' . self::MODULE, $this->moduleDirectory);

        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_mysql',
            'host' => $this->env('hostCentreon'),
            'port' => (int) $this->env('port'),
            'user' => $this->env('user'),
            'password' => $this->env('password'),
            'dbname' => $this->env('db'),
        ]);
        $this->connection->executeStatement(
            'INSERT INTO modules_informations (name, rname, mod_release, is_removeable, infos, author, svc_tools, host_tools)'
            . " VALUES ('" . self::MODULE . "', 'Launcher fixture', '1.0.0', '1', '', 'Centreon', '0', '0')",
        );
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->moduleDirectory);
        $this->connection->executeStatement('DELETE FROM modules_informations WHERE name = ?', [self::MODULE]);
        $this->connection->executeStatement('DROP TABLE IF EXISTS fx_launcher');
        $this->connection->executeStatement('DROP TABLE IF EXISTS doctrine_migration_versions_centreon_launcher_fixture');
        $this->connection->close();
        $this->restoreUpgradeRunId();
    }

    public function testRunsTheMigrationsOfASetThroughTheConsole(): void
    {
        (new MigrationLauncher())->migrate(self::MODULE);

        self::assertTrue($this->connection->createSchemaManager()->tablesExist(['fx_launcher']));
        self::assertSame(
            [\CentreonLauncherFixture\Migrations\Version20260101000001::class],
            $this->connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions_centreon_launcher_fixture'),
        );
    }

    public function testReportsTheReasonOfAFailure(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unsupported module name "not.a.module"');

        (new MigrationLauncher())->migrate('not.a.module');
    }

    public function testRefusesAModuleThatIsNotInstalled(): void
    {
        $this->connection->executeStatement('DELETE FROM modules_informations WHERE name = ?', [self::MODULE]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The module "' . self::MODULE . '" is not installed');

        (new MigrationLauncher())->migrate(self::MODULE);
    }

    public function testTheConsoleLogsUnderTheRunStartedBeforeIt(): void
    {
        $this->connection->executeStatement('DELETE FROM modules_informations WHERE name = ?', [self::MODULE]);
        putenv(UpgradeRunIdProcessor::ENV);
        unset($_ENV[UpgradeRunIdProcessor::ENV], $_SERVER[UpgradeRunIdProcessor::ENV]);
        $offsets = array_map(static fn (string $file): int => (int) filesize($file), $this->upgradeLogFiles());

        try {
            (new MigrationLauncher())->migrate(self::MODULE);
            self::fail('Expected the console to refuse the module');
        } catch (\RuntimeException $exception) {
        }

        $lines = [];
        foreach ($this->upgradeLogFiles() as $file) {
            $lines = [...$lines, ...array_filter(explode("\n", (string) file_get_contents($file, offset: $offsets[$file] ?? 0)))];
        }
        $runId = getenv(UpgradeRunIdProcessor::ENV);
        self::assertIsString($runId);
        self::assertNotEmpty(array_filter($lines, static fn (string $line): bool => str_contains($line, 'Running the migrations of the "' . self::MODULE . '" module')));
        $consoleLines = array_filter($lines, static fn (string $line): bool => str_contains($line, 'refused: The module "' . self::MODULE . '" is not installed'));
        self::assertNotEmpty($consoleLines, sprintf('No refusal of the console in [%s] after "%s"', implode(', ', array_keys($this->upgradeLogFiles())), $exception->getMessage()));
        foreach ($lines as $line) {
            self::assertStringContainsString('"run_id":"' . $runId . '"', $line);
        }
    }

    /**
     * Under PHPUnit, the console has neither the environment nor the log directory of the test, unlike in production.
     *
     * @return array<string, string>
     */
    private function upgradeLogFiles(): array
    {
        $files = [];
        foreach (array_unique([\dirname(LoggerUpgrade::logFile()), (new Kernel('prod', false))->getLogDir()]) as $directory) {
            $files = [...$files, ...array_filter(glob($directory . '/*upgrade*.log') ?: [], is_file(...))];
        }

        return array_combine($files, $files);
    }

    private function env(string $name): string
    {
        return \is_string($_ENV[$name] ?? null) ? $_ENV[$name] : '';
    }
}
