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

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\Model\ConnectionConfig;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use App\Kernel;
use Centreon\LegacyContainer;
use CentreonLegacy\Core\Cache\PendingCacheClearRepository;
use CentreonLegacy\ServiceProvider as LegacyServiceProvider;
use CentreonModule\Infrastructure\Service\ModuleChangeGuard;
use CentreonModule\ServiceProvider;
use Core\Platform\Application\Repository\UpdateLockerRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pimple\Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Exception\LockStorageException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The install and upgrade wizard steps, run as the web server runs them: their JSON response drives the wizard.
 *
 * Kept under App: app_integration is the only suite with a database, and its configuration stays free of legacy paths.
 * The steps run in their own processes, outside the DAMA transaction: setUp() and tearDown() clean up what they write.
 */
final class WizardStepsTest extends TestCase
{
    private const MODULE = 'centreon-wizard-fixture';
    private const MODULE_PATH = 'www/modules/' . self::MODULE;
    private const PROCESS_TIMEOUT = 120;
    private const SHOW_ERRORS = "ini_set('display_errors', '1'); ini_set('html_errors', '0'); error_reporting(E_ALL); ";
    private const MISSING_MIGRATION = 'Centreon\\Migrations\\Configuration\\Version19700101000000';

    private mixed $platformVersion;

    protected function setUp(): void
    {
        $db = $this->db();
        // The migrations record the version of the code base when no legacy script is pending.
        $this->platformVersion = $db->fetchOne("SELECT `value` FROM `informations` WHERE `key` = 'version'");
        // Left by an interrupted run, it would make every migration fail.
        if ($db->fetchOne("SHOW TABLES LIKE 'doctrine_migration_versions'") !== false) {
            $db->executeStatement("DELETE FROM `doctrine_migration_versions` WHERE `version` LIKE '%Version19700101000000'");
        }
        $this->forgetPendingCacheClear($db);
        $this->removeModule($db);
    }

    protected function tearDown(): void
    {
        self::assertIsString($this->platformVersion);
        $db = $this->db();
        $db->executeStatement(
            "UPDATE `informations` SET `value` = :version WHERE `key` = 'version'",
            QueryParameters::create([QueryParameter::string('version', $this->platformVersion)]),
        );
        $this->forgetPendingCacheClear($db);
    }

    public function testTheInstallWizardAppliesTheMigrations(): void
    {
        $output = $this->runCode("include 'www/install/steps/process/migrateDatabases.php';");

        self::assertStringContainsString('"result":0', $output, 'unattended.sh and the Docker entrypoints match these bytes');
        self::assertSame(['id' => 'migrations', 'result' => 0, 'msg' => 'OK'], json_decode($output, true, flags: JSON_THROW_ON_ERROR));
    }

    public function testTheUpgradeWizardAppliesTheMigrations(): void
    {
        self::assertSame(0, $this->runStep('www/install/step_upgrade/process/process_migrations.php')['result']);
    }

    public function testTheUpgradeWizardListsTheOutdatedModules(): void
    {
        $this->withModule(self::MODULE_PATH, "<?php\n", function (\CentreonDB $db): void {
            self::assertContains(self::MODULE, $this->listModules());

            $db->executeStatement(
                "UPDATE `modules_informations` SET `mod_release` = '1.0.1' WHERE `name` = :name",
                QueryParameters::create([QueryParameter::string('name', self::MODULE)]),
            );
            self::assertNotContains(self::MODULE, $this->listModules(), 'An up-to-date module is not listed');
        });
    }

    public function testTheUpgradeWizardListsTheModulesWithACleanResponse(): void
    {
        $this->withModule(self::MODULE_PATH, "<?php\n", function (): void {
            (new Filesystem())->appendToFile(dirname(__DIR__, 6) . '/' . self::MODULE_PATH . '/conf.php', "echo 'noise';\n");

            [$response, $log] = $this->withLogDirectory(fn (string $logDirectory): array => [
                $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'list'], $logDirectory),
                $this->readLogs($logDirectory),
            ]);
            self::assertSame(0, $response['result']);
            self::assertIsList($response['modules']);
            self::assertContains(self::MODULE, $response['modules']);
            self::assertStringContainsString('Listing the outdated modules printed: noise', $log);
        });
    }

    public function testTheUpgradeWizardUpgradesAnOutdatedModule(): void
    {
        $this->withModule(self::MODULE_PATH, "<?php\necho 'noise';\n", function (): void {
            [$response, $log] = $this->withLogDirectory(fn (string $logDirectory): array => [
                $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'update', 'id' => self::MODULE], $logDirectory),
                $this->readLogs($logDirectory),
            ]);
            self::assertSame(['result' => 0, 'msg' => 'OK'], $response, 'The output of the upgrade scripts is not part of the response');
            self::assertStringContainsString(sprintf('The upgrade of the "%s" module printed: noise', self::MODULE), $log);
            self::assertSame('1.0.1', $this->moduleRelease(self::MODULE));
            self::assertTrue($this->isCacheClearPending(), 'Deferred to the final cache step');
            self::assertNotContains(self::MODULE, $this->listModules());
        });
    }

    public function testTheUpgradeWizardSkipsAModuleAlreadyUpgraded(): void
    {
        $marker = dirname(__DIR__, 6) . '/' . self::MODULE_PATH . '/upgraded';
        $this->withModule(
            self::MODULE_PATH,
            sprintf("<?php\nfile_put_contents(%s, '');\n", var_export($marker, true)),
            function (\CentreonDB $db) use ($marker): void {
                // Upgraded meanwhile as the dependency of an earlier module.
                $db->executeStatement(
                    "UPDATE `modules_informations` SET `mod_release` = '1.0.1' WHERE `name` = :name",
                    QueryParameters::create([QueryParameter::string('name', self::MODULE)]),
                );

                self::assertSame(
                    ['result' => 0, 'msg' => 'OK'],
                    $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'update', 'id' => self::MODULE]),
                );
                self::assertFileDoesNotExist($marker);
            },
        );
    }

    public function testTheUpgradeWizardReportsAnUnknownModule(): void
    {
        self::assertSame(
            ['result' => 0, 'warning' => true, 'msg' => 'Module not found'],
            $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'update', 'id' => 'centreon-wizard-unknown']),
        );
    }

    public function testTheUpgradeWizardNeverUpgradesAModuleOutsideTheModulesDirectory(): void
    {
        $marker = 'var/wizard-traversal/upgraded';
        $this->withModule(
            'var/wizard-traversal/' . self::MODULE,
            sprintf("<?php\nfile_put_contents(%s, '');\n", var_export(dirname(__DIR__, 6) . '/' . $marker, true)),
            function () use ($marker): void {
                self::assertSame(
                    ['result' => 0, 'warning' => true, 'msg' => 'Module not found'],
                    $this->runStep(
                        'www/install/step_upgrade/process/process_modules.php',
                        ['action' => 'update', 'id' => '../../var/wizard-traversal/' . self::MODULE],
                    ),
                );
                self::assertFileDoesNotExist(dirname(__DIR__, 6) . '/' . $marker);
                self::assertSame('1.0.0', $this->moduleRelease(self::MODULE));
            },
        );
    }

    public function testTheUpgradeWizardClearsTheCache(): void
    {
        $this->withModule(self::MODULE_PATH, "<?php\n", function (): void {
            $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'update', 'id' => self::MODULE]);
            self::assertTrue($this->isCacheClearPending());

            self::assertSame(['result' => 0, 'msg' => 'OK'], $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'clearCache']));
            self::assertFalse($this->isCacheClearPending());
        });
    }

    public function testTheUpgradeWizardStopsWhileAnotherUpdateHoldsTheLock(): void
    {
        $busy = ['result' => 1, 'busy' => true, 'msg' => 'An update is still running: wait, then Refresh'];
        $setup = $this->withLockStoreThrowing(LockConflictedException::class);

        $this->withModule(self::MODULE_PATH, "<?php\n", function () use ($busy, $setup): void {
            self::assertSame(
                $busy,
                $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'update', 'id' => self::MODULE], setup: $setup),
            );
            self::assertSame('1.0.0', $this->moduleRelease(self::MODULE));
        });
        self::assertSame($busy, $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'clearCache'], setup: $setup));
    }

    public function testTheUpgradeWizardStopsAtTheCacheStepWhenTheLockStoreFails(): void
    {
        $setup = $this->withLockStoreThrowing(LockStorageException::class);

        $this->withModule(self::MODULE_PATH, "<?php\n", function () use ($setup): void {
            $update = $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'update', 'id' => self::MODULE], setup: $setup);
            self::assertSame(0, $update['result'], 'Reported as a failed module');
            self::assertTrue($update['warning'] ?? false);
            self::assertSame('1.0.0', $this->moduleRelease(self::MODULE));
        });
        $clearCache = $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'clearCache'], setup: $setup);
        self::assertSame(1, $clearCache['result'], 'No cache clear while the lock cannot be checked');
        self::assertArrayNotHasKey('busy', $clearCache);
    }

    public function testTheUpgradeWizardRejectsAnUnknownAction(): void
    {
        self::assertSame(1, $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'drop'])['result']);
    }

    public function testTheUpgradeWizardShowsTheVersionRecordedByTheMigrations(): void
    {
        // The session still holds the version of the last legacy script.
        $output = $this->runCode(
            "session_start(); \$_SESSION['CURRENT_VERSION'] = '0.0.1'; session_write_close();"
            . " include 'www/install/step_upgrade/process/process_migrations.php'; echo \"\\n\", \$_SESSION['CURRENT_VERSION'];",
        );

        self::assertSame(
            $this->db()->fetchOne("SELECT `value` FROM `informations` WHERE `key` = 'version'"),
            trim(mb_substr($output, (int) mb_strrpos($output, "\n"))),
        );
    }

    #[DataProvider('installPages')]
    public function testTheInstallWizardRendersEachStep(string $step, ?string $button): void
    {
        $page = $this->runCode(
            self::SHOW_ERRORS . "require 'bootstrap.php'; echo (new CentreonLegacy\\Core\\Install\\Step\\Step{$step}(\$dependencyInjector))->getContent();",
        );

        self::assertStringContainsString(sprintf('data-step="%s"', $step === '6Vault' ? '6.1' : $step), $page);
        if ($button !== null) {
            self::assertStringContainsString(sprintf('id="%s"', $button), $page);
        }
        if ($step !== '9') {
            self::assertStringContainsString("action=nextStep&amp;from={$step}\"", $page, 'A repeated request does not move twice');
        }
        $this->assertNoPhpError($page);
    }

    public function testTheVaultFormIsFilledInAgainExceptTheCredentials(): void
    {
        $file = dirname(__DIR__, 6) . '/www/install/tmp/vault.json';

        try {
            $page = $this->runCode(
                "require 'bootstrap.php'; \$step = new CentreonLegacy\\Core\\Install\\Step\\Step6Vault(\$dependencyInjector);"
                . " \$step->setVaultConfiguration(['address' => 'vault.example.com', 'port' => '8200', 'root_path' => 'centreon',"
                . " 'role_id' => 'fixture-role', 'secret_id' => 'fixture-secret']); echo \$step->getContent();",
            );

            self::assertSame(
                ['address' => 'vault.example.com', 'port' => '8200', 'root_path' => 'centreon'],
                json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR),
            );
            self::assertStringContainsString('value="vault.example.com"', $page);
            self::assertStringNotContainsString('fixture-', $page);
            $this->assertNoPhpError($page);
        } finally {
            (new Filesystem())->remove($file);
        }
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function installPages(): iterable
    {
        // Only a configured server can leave the first step.
        yield 'step 1' => ['1', null];

        yield 'step 2' => ['2', 'previous'];

        foreach (['3', '4', '5', '6', '6Vault', '7', '8'] as $step) {
            yield "step {$step}" => [$step, 'next'];
        }

        yield 'step 9' => ['9', 'finish'];
    }

    #[DataProvider('upgradePages')]
    public function testTheUpgradeWizardRendersEachStep(int $step, string $expected): void
    {
        $page = $this->renderUpgradeStep($step, '26.10.0', '25.10.4');

        self::assertStringContainsString(sprintf('data-step="%d"', $step), $page);
        self::assertStringContainsString($expected, $page);
        $this->assertNoPhpError($page);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function upgradePages(): iterable
    {
        yield 'dependencies' => [2, 'pdo_mysql.so'];

        yield 'versions' => [3, 'id="countdown"'];

        yield 'upgrade' => [4, "wizard.versions = ['26.10.0'"];
    }

    public function testAnUnsupportedVersionCannotBeUpgraded(): void
    {
        $page = $this->renderUpgradeStep(4, '2.7.0', '2.7.0');

        self::assertStringContainsString('Your version is too old for this upgrade', $page);
        self::assertStringNotContainsString('id="next"', $page);
    }

    #[DataProvider('upgradeEnds')]
    public function testTheUpgradePresentsTheProductsForANewMajorVersionOnly(string $origin, string $expected, string $unexpected): void
    {
        $page = $this->renderUpgradeStep(5, '26.10.4', $origin);

        self::assertStringContainsString($expected, $page);
        self::assertStringNotContainsString($unexpected, $page);
        self::assertStringContainsString('id="finish"', $page);
        self::assertStringNotContainsString('send_statistics', $page, 'The choice of the installation is kept');
        $this->assertNoPhpError($page);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function upgradeEnds(): iterable
    {
        yield 'new major version' => ['25.10.4', 'the rest of Centreon', 'You are up to date'];

        yield 'same major version' => ['26.10.0', 'You are up to date', 'the rest of Centreon'];
    }

    public function testTheUpgradeCannotEndWithoutTheDirectoryOfTheOldInstallers(): void
    {
        $page = $this->renderUpgradeStep(5, '26.10.4', '26.10.0', '/nonexistent');

        self::assertStringContainsString('/nonexistent/installs', $page);
        self::assertStringContainsString('id="refresh"', $page);
        self::assertStringNotContainsString('id="finish"', $page);
    }

    public function testTheVersionBeforeTheUpgradeIsKeptWhenAStepIsReadAgain(): void
    {
        $output = $this->runCode(
            $this->openUpgradeSession('26.10.0', '25.10.4') . " include 'step3.php'; echo \"\\n\", \$_SESSION['UPGRADE_FROM_VERSION'];",
        );

        self::assertStringEndsWith("\n25.10.4", $output);
    }

    public function testAnUpgradeErrorIsValidJson(): void
    {
        $message = "Failed to remove \"/path\\file\"\nretry";
        $output = $this->runCode(
            "require 'www/install/steps/functions.php'; exitUpgradeProcess(1, '26.10.0', '', " . var_export($message, true) . ');',
        );

        self::assertSame(
            ['result' => '1', 'current' => '26.10.0', 'next' => '', 'msg' => $message],
            json_decode($output, true, flags: JSON_THROW_ON_ERROR),
        );
    }

    public function testAMigrationFailureStopsTheWizard(): void
    {
        // An executed migration missing from the code base makes the configuration set fail.
        $migrated = $this->runStep('www/install/steps/process/migrateDatabases.php');
        self::assertSame(0, $migrated['result'], 'The metadata table exists');
        $db = $this->db();
        $db->executeStatement(
            'INSERT INTO `doctrine_migration_versions` (`version`) VALUES (:version)',
            QueryParameters::create([QueryParameter::string('version', self::MISSING_MIGRATION)]),
        );

        try {
            $install = $this->runStep('www/install/steps/process/migrateDatabases.php');
            self::assertSame(1, $install['result'], 'unattended.sh and the Docker entrypoints stop on it');
            self::assertIsString($install['msg']);
            self::assertStringContainsString('Version19700101000000', $install['msg']);

            $output = $this->runCode(
                "session_start(); \$_SESSION['CURRENT_VERSION'] = '0.0.1'; session_write_close();"
                . " include 'www/install/step_upgrade/process/process_migrations.php'; echo \"\\n\", \$_SESSION['CURRENT_VERSION'];",
            );
            $upgrade = json_decode(mb_substr($output, 0, (int) mb_strrpos($output, "\n")), true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($upgrade);
            self::assertSame(1, $upgrade['result']);
            self::assertSame('0.0.1', trim(mb_substr($output, (int) mb_strrpos($output, "\n"))), 'The version shown is the one of the legacy scripts');
        } finally {
            $db->executeStatement("DELETE FROM `doctrine_migration_versions` WHERE `version` LIKE '%Version19700101000000'");
        }
    }

    public function testAFailingModuleUpgradeIsAWarningAnsweredWithCleanJson(): void
    {
        // Legacy upgrade scripts may print before failing.
        $this->withModule(self::MODULE_PATH, "<?php\necho 'noise';\nthrow new Exception('the fixture upgrade failed');\n", function (): void {
            [$response, $log] = $this->withLogDirectory(fn (string $logDirectory): array => [
                $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'update', 'id' => self::MODULE], $logDirectory),
                $this->readLogs($logDirectory),
            ]);

            self::assertSame(0, $response['result'], 'A module failure must not block the wizard');
            self::assertTrue($response['warning'] ?? false);
            self::assertIsString($response['msg']);
            self::assertStringContainsString('the fixture upgrade failed', $response['msg']);
            self::assertStringContainsString(sprintf('The upgrade of the "%s" module printed: noise', self::MODULE), $log);
        });
    }

    public function testTheUpgradeWizardWaitsForARunningUpdate(): void
    {
        // Held by the application itself, whatever its lock store.
        $release = new InputStream();
        $holder = new Process(
            [(new PhpExecutableFinder())->find(false) ?: 'php', '-r', sprintf(
                "require_once 'www/install/steps/functions.php'; echo %s::createForWeb()->getContainer()->get(%s::class)->lock() ? 'locked' : 'busy'; fgets(STDIN);",
                Kernel::class,
                UpdateLockerRepositoryInterface::class,
            )],
            dirname(__DIR__, 6),
            null,
            $release,
            self::PROCESS_TIMEOUT,
        );
        $holder->start();

        try {
            $holder->waitUntil(static fn (string $type): bool => $type === Process::OUT);
            self::assertSame('locked', $holder->getOutput(), $holder->getErrorOutput());

            $marker = dirname(__DIR__, 6) . '/' . self::MODULE_PATH . '/upgraded';
            $this->withModule(
                self::MODULE_PATH,
                sprintf("<?php\nfile_put_contents(%s, (string) microtime(true));\n", var_export($marker, true)),
                function () use ($holder, $release, $marker): void {
                    $update = $this->phpProcess(sprintf(
                        'echo "started\n"; $_POST = %s; include %s;',
                        var_export(['action' => 'update', 'id' => self::MODULE], true),
                        var_export('www/install/step_upgrade/process/process_modules.php', true),
                    ));
                    $update->start();
                    $update->waitUntil(static fn (string $type, string $output): bool => $type === Process::OUT && str_contains($output, 'started'));
                    // Time to boot and ask for the lock, well within the minute it waits.
                    sleep(5);
                    self::assertTrue($update->isRunning(), 'Waiting for the running update: ' . $update->getOutput() . $update->getErrorOutput());
                    self::assertFileDoesNotExist($marker, 'Upgraded under the running update');

                    $releasedAt = microtime(true);
                    $release->close();
                    $holder->wait();
                    $update->wait();

                    $output = trim($update->getOutput());
                    self::assertSame(
                        ['result' => 0, 'msg' => 'OK'],
                        json_decode(mb_substr($output, (int) mb_strrpos($output, "\n") + 1), true, flags: JSON_THROW_ON_ERROR),
                        $update->getErrorOutput(),
                    );
                    self::assertGreaterThan($releasedAt, (float) file_get_contents($marker), 'Upgraded once the running update ended');
                    self::assertSame('1.0.1', $this->moduleRelease(self::MODULE));
                },
            );
        } finally {
            $release->close();
            $holder->wait();
        }
    }

    public function testTheUpgradeWizardAnnouncesTheTargetOfTheNewKernel(): void
    {
        $console = (new Process([\PHP_BINARY, 'bin/console.new', 'centreon:upgrade:target-version'], dirname(__DIR__, 6)))->mustRun();

        self::assertSame([trim($console->getOutput()), 0], $this->targetVersion('0.0.1'), 'Asked to the new kernel, without a fallback logged');

        $this->recordPlatformVersion('99.0.0');
        self::assertSame(['99.0.0', 0], $this->targetVersion('0.0.1'), 'The new kernel reads the recorded version itself');
    }

    public function testTheUpgradeWizardAnnouncesTheLegacyVersionWhenTheNewKernelFails(): void
    {
        $this->recordPlatformVersion('');

        [$version, $logged] = $this->targetVersion('0.0.1');

        self::assertSame('0.0.1', $version);
        self::assertGreaterThan(0, $logged, 'The fallback is logged');
    }

    /**
     * Restored by tearDown().
     */
    private function recordPlatformVersion(string $version): void
    {
        $this->db()->executeStatement(
            "UPDATE `informations` SET `value` = :version WHERE `key` = 'version'",
            QueryParameters::create([QueryParameter::string('version', $version)]),
        );
    }

    /**
     * @param array<string, string> $post
     *
     * @return array<mixed>
     */
    private function runStep(string $script, array $post = [], ?string $logDirectory = null, string $setup = ''): array
    {
        $output = $this->runCode(
            ($logDirectory === null ? '' : sprintf("define('_CENTREON_LOG_', %s); ", var_export($logDirectory, true)))
            . $setup
            . sprintf('$_POST = %s; include %s;', var_export($post, true), var_export($script, true))
        );

        try {
            $response = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            self::fail('Not a JSON response: ' . $output);
        }
        self::assertIsArray($response);

        return $response;
    }

    /**
     * The code giving the wizard a lock store that throws, and no pause between two attempts.
     *
     * @param class-string<\Throwable> $exception
     */
    private function withLockStoreThrowing(string $exception): string
    {
        return sprintf(
            "require_once 'www/install/steps/functions.php'; %1\$s::getInstance()[%2\$s::CENTREON_MODULE_CHANGE_GUARD]"
            . ' = static fn (%3$s $container): %4$s => new %4$s('
            . 'new %5$s(new class () implements %6$s {'
            . " public function save(%7\$s \$key): void { throw new %8\$s('The lock store failed'); }"
            . ' public function delete(%7$s $key): void {}'
            . ' public function exists(%7$s $key): bool { return false; }'
            . ' public function putOffExpiration(%7$s $key, float $ttl): void {}'
            . ' }),'
            . ' $container[%9$s::CENTREON_LEGACY_PENDING_CACHE_CLEAR],'
            . ' $container[%9$s::CENTREON_LEGACY_CACHE_CLEARER],'
            . ' static function (): void {},'
            . '); ',
            LegacyContainer::class,
            ServiceProvider::class,
            Container::class,
            ModuleChangeGuard::class,
            LockFactory::class,
            PersistingStoreInterface::class,
            Key::class,
            $exception,
            LegacyServiceProvider::class,
        );
    }

    private function isCacheClearPending(): bool
    {
        $db = $this->db();
        $queryBuilder = $db->createQueryBuilder();
        $query = $queryBuilder
            ->select('1')
            ->from('`options`')
            ->where($queryBuilder->expr()->equal('`key`', ':key'))
            ->getQuery();

        return $db->fetchOne($query, QueryParameters::create([QueryParameter::string('key', PendingCacheClearRepository::KEY)])) !== false;
    }

    private function forgetPendingCacheClear(\CentreonDB $db): void
    {
        $db->executeStatement(
            'DELETE FROM `options` WHERE `key` = :key',
            QueryParameters::create([QueryParameter::string('key', PendingCacheClearRepository::KEY)]),
        );
    }

    /**
     * @return array{string, int} the version announced, and the bytes it wrote to the upgrade log
     */
    private function targetVersion(string $legacy): array
    {
        return $this->withLogDirectory(function (string $logDirectory) use ($legacy): array {
            $output = $this->runCode(sprintf(
                "define('_CENTREON_LOG_', %s); include 'www/install/steps/functions.php'; echo getUpgradeTargetVersion(%s);",
                var_export($logDirectory, true),
                var_export($legacy, true),
            ));

            return [trim($output), mb_strlen($this->readLogs($logDirectory), '8bit')];
        });
    }

    /**
     * A log directory of the test's own: the configured one may not be writable.
     *
     * @template T
     *
     * @param callable(string): T $test
     *
     * @return T
     */
    private function withLogDirectory(callable $test): mixed
    {
        $logDirectory = sys_get_temp_dir() . '/wizard-steps-' . bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        $filesystem->mkdir($logDirectory);

        try {
            return $test($logDirectory);
        } finally {
            $filesystem->remove($logDirectory);
        }
    }

    private function readLogs(string $logDirectory): string
    {
        $content = '';
        foreach (glob($logDirectory . '/*.upgrade.log') ?: [] as $log) {
            $content .= (string) file_get_contents($log);
        }

        return $content;
    }

    /**
     * A module installed at 1.0.0 whose code is at 1.0.1.
     *
     * @param callable(\CentreonDB): void $test
     */
    private function withModule(string $modulePath, string $upgradeScript, callable $test): void
    {
        $root = dirname(__DIR__, 6) . '/';
        $filesystem = new Filesystem();
        $db = $this->db();

        try {
            $filesystem->dumpFile(
                $root . $modulePath . '/conf.php',
                "<?php\n\$module_conf['" . self::MODULE . "'] = ['name' => '" . self::MODULE . "', 'rname' => 'Wizard fixture', "
                . "'mod_release' => '1.0.1', 'infos' => '', 'is_removeable' => '1', 'author' => 'Centreon', 'svc_tools' => '0', 'host_tools' => '0'];\n",
            );
            $filesystem->dumpFile($root . $modulePath . '/upgrade/1.0.1/php/upgrade.php', $upgradeScript);
            $db->executeStatement(
                'INSERT INTO `modules_informations` (`name`, `rname`, `mod_release`, `is_removeable`, `infos`, `author`, `svc_tools`, `host_tools`)'
                . " VALUES (:name, 'Wizard fixture', '1.0.0', '1', '', 'Centreon', '0', '0')",
                QueryParameters::create([QueryParameter::string('name', self::MODULE)]),
            );

            $test($db);
        } finally {
            $this->removeModule($db);
        }
    }

    private function removeModule(\CentreonDB $db): void
    {
        $db->executeStatement(
            'DELETE FROM `modules_informations` WHERE `name` = :name',
            QueryParameters::create([QueryParameter::string('name', self::MODULE)]),
        );
        $root = dirname(__DIR__, 6) . '/';
        (new Filesystem())->remove([$root . self::MODULE_PATH, $root . 'var/wizard-traversal']);
    }

    /**
     * @return list<mixed>
     */
    private function listModules(): array
    {
        $response = $this->runStep('www/install/step_upgrade/process/process_modules.php', ['action' => 'list']);
        self::assertSame(0, $response['result']);
        self::assertIsList($response['modules']);

        return $response['modules'];
    }

    private function moduleRelease(string $module): mixed
    {
        return $this->db()->fetchOne(
            'SELECT `mod_release` FROM `modules_informations` WHERE `name` = :name',
            QueryParameters::create([QueryParameter::string('name', $module)]),
        );
    }

    private function db(): \CentreonDB
    {
        $env = static function (string $name): string {
            $value = $_ENV[$name] ?? null;
            self::assertIsString($value);

            return $value;
        };

        return new \CentreonDB(connectionConfig: new ConnectionConfig(
            host: $env('hostCentreon'),
            user: $env('user'),
            password: $env('password'),
            databaseNameConfiguration: $env('db'),
            databaseNameRealTime: $env('dbcstg'),
            port: (int) $env('port'),
        ));
    }

    private function renderUpgradeStep(int $step, string $current, string $origin, ?string $varLib = null): string
    {
        if ($varLib === null) {
            $varLib = sys_get_temp_dir() . '/centreon-wizard-varlib';
            (new Filesystem())->mkdir($varLib . '/installs');
        }

        return $this->runCode(
            self::SHOW_ERRORS . sprintf("define('_CENTREON_VARLIB_', %s); ", var_export($varLib, true))
            . $this->openUpgradeSession($current, $origin)
            . " include 'step{$step}.php';",
        );
    }

    /**
     * The upgrade pages use paths relative to their folder.
     */
    private function openUpgradeSession(string $current, string $origin): string
    {
        return sprintf(
            "chdir('www/install/step_upgrade'); session_start(); \$_SESSION = ['CURRENT_VERSION' => '%s', 'UPGRADE_FROM_VERSION' => '%s']; session_write_close();",
            $current,
            $origin,
        );
    }

    private function assertNoPhpError(string $page): void
    {
        self::assertDoesNotMatchRegularExpression('/(Warning|Notice|Deprecated|Fatal error): /', $page);
    }

    private function runCode(string $code): string
    {
        return $this->phpProcess($code)->mustRun()->getOutput();
    }

    private function phpProcess(string $code): Process
    {
        return new Process(
            [(new PhpExecutableFinder())->find(false) ?: 'php', '-r', $code],
            dirname(__DIR__, 6),
            null,
            null,
            self::PROCESS_TIMEOUT,
        );
    }
}
