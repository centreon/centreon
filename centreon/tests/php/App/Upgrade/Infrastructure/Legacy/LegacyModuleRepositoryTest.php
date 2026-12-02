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

use App\Upgrade\Domain\Model\MigrationSet;
use App\Upgrade\Infrastructure\Doctrine\MigrationFactoryProvider;
use App\Upgrade\Infrastructure\Doctrine\MigrationSetRegistry;
use App\Upgrade\Infrastructure\Legacy\LegacyModuleRepository;
use CentreonLegacy\Core\Cache\CacheClearer;
use CentreonLegacy\ServiceProvider as LegacyServiceProvider;
use CentreonModule\Infrastructure\Service\CentreonModuleService;
use CentreonModule\ServiceProvider;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Version;
use Doctrine\Persistence\ConnectionRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Pimple\Container;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class LegacyModuleRepositoryTest extends KernelTestCase
{
    private const string FIXTURE_MODULE = 'centreon-launcher-fixture';
    private const string FIXTURE_MODULES_DIR = __DIR__ . '/../Doctrine/Fixtures/modules';

    private Connection $connection;

    private string $modulesDir;

    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->modulesDir = sys_get_temp_dir() . '/legacy-module-repository-' . bin2hex(random_bytes(4));
        $this->tag = bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->modulesDir);

        parent::tearDown();
    }

    public function testUpdatesTheOutdatedModulesWithoutClearingTheCaches(): void
    {
        $cacheClearer = new class () extends CacheClearer {
            /** @var list<string> */
            public array $commands = [];

            protected function run(array $command): void
            {
                $this->commands[] = implode(' ', $command);
            }
        };
        // Each module upgrader asks for a clear: the platform update does it once, at its end.
        $moduleService = new class ($cacheClearer) extends CentreonModuleService {
            /** @var list<string> */
            public array $updatedTypes = [];

            public function __construct(private readonly CacheClearer $cacheClearer)
            {
            }

            public function updateAll(string $type): array
            {
                $this->updatedTypes[] = $type;
                $this->cacheClearer->clear();

                return [];
            }
        };

        $container = new Container();
        $container[ServiceProvider::CENTREON_MODULE] = $moduleService;
        $container[LegacyServiceProvider::CENTREON_LEGACY_CACHE_CLEARER] = $cacheClearer;

        (new LegacyModuleRepository($container, $this->connection, $this->modulesDir))->updateAll();

        self::assertSame(['module'], $moduleService->updatedTypes);
        self::assertSame([], $cacheClearer->commands);
    }

    public function testReportsTheFailedModuleUpdatesAndResumesTheCacheClears(): void
    {
        $cacheClearer = new class () extends CacheClearer {
            /** @var list<string> */
            public array $commands = [];

            protected function run(array $command): void
            {
                $this->commands[] = implode(' ', $command);
            }
        };
        $moduleService = $this->createMock(CentreonModuleService::class);
        $moduleService->method('updateAll')->willThrowException(new \RuntimeException('Some updates failed. bam: upgrade.sql failed'));

        $container = new Container();
        $container[ServiceProvider::CENTREON_MODULE] = $moduleService;
        $container[LegacyServiceProvider::CENTREON_LEGACY_CACHE_CLEARER] = $cacheClearer;

        try {
            (new LegacyModuleRepository($container, DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $this->modulesDir))->updateAll();
            self::fail('The failure must reach the modules_update step');
        } catch (\RuntimeException $exception) {
            self::assertSame('Some updates failed. bam: upgrade.sql failed', $exception->getMessage());
        }

        // The cache_clear step that follows must not be suspended.
        $cacheClearer->clear();
        self::assertSame(['bin/console cache:clear', 'bin/console.new cache:clear'], $cacheClearer->commands);
    }

    public function testAModuleIsInstalledWhenItHasARowInModulesInformations(): void
    {
        $this->install($this->module('installed'), '24.10.0');

        self::assertTrue($this->repository()->isInstalled($this->module('installed')));
        self::assertFalse($this->repository()->isInstalled($this->module('absent')));
    }

    /**
     * @return iterable<string, array{string, list<string>, bool}>
     */
    public static function provideUpgradeDirectories(): iterable
    {
        yield 'a version between the installed and the code ones' => ['24.10.0', ['24.10.1', '24.10.2'], true];

        yield 'the code version itself' => ['24.10.0', ['24.04.0', '24.10.1'], true];

        yield 'once the Upgrader loop ran, before it records the code version' => ['24.10.1', ['24.04.0', '24.10.0', '24.10.1'], false];

        yield 'a version beyond the code one only' => ['24.10.0', ['24.10.0', '24.10.3'], false];

        yield 'no upgrade directory' => ['24.10.0', [], false];

        yield 'a directory that is not a version' => ['24.10.0', ['notes', 'v24.10.1'], false];
    }

    /**
     * @param list<string> $upgradeDirectories
     */
    #[DataProvider('provideUpgradeDirectories')]
    public function testAnUpgradeIsPendingWhenAScriptDirectoryUpToTheCodeVersionIsNewerThanTheInstalledOne(
        string $installedRelease,
        array $upgradeDirectories,
        bool $expected,
    ): void {
        $module = $this->module('pending');
        $this->writeModule($module, '24.10.1', $upgradeDirectories);
        $this->install($module, $installedRelease);

        self::assertSame($expected, $this->repository()->hasPendingLegacyUpgrade($module));
    }

    public function testNoUpgradeIsPendingForAModuleNotInstalled(): void
    {
        $module = $this->module('absent');
        $this->writeModule($module, '24.10.1', ['24.10.1']);

        self::assertFalse($this->repository()->hasPendingLegacyUpgrade($module));
    }

    public function testFailsWhenTheCodeVersionOfAModuleWithUpgradeScriptsCannotBeRead(): void
    {
        $module = $this->module('unversioned');
        $this->writeModule($module, null, ['24.10.1']);
        $this->install($module, '24.10.0');

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage(sprintf('Cannot read the version of the "%s" module', $module));

        $this->repository()->hasPendingLegacyUpgrade($module);
    }

    public function testFailsWhenTheConfigurationOfAModuleWithAPendingUpgradeIsMissing(): void
    {
        $module = $this->module('unconfigured');
        $this->writeModule($module, '24.10.1', ['24.10.1']);
        unlink($this->modulesDir . '/' . $module . '/conf.php');
        $this->install($module, '24.10.0');

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('conf.php" is missing');

        $this->repository()->hasPendingLegacyUpgrade($module);
    }

    public function testFailsWhenTheUpgradeDirectoryOfAModuleCannotBeRead(): void
    {
        if (posix_geteuid() === 0) {
            self::markTestSkipped('root reads any directory');
        }
        $module = $this->module('unreadable');
        $this->writeModule($module, '24.10.1', ['24.10.1']);
        $this->install($module, '24.10.0');
        $upgradeDirectory = $this->modulesDir . '/' . $module . '/upgrade';
        chmod($upgradeDirectory, 0000);

        try {
            $this->expectException(\UnexpectedValueException::class);
            $this->expectExceptionMessage(sprintf('Cannot list the upgrade scripts of the "%s" module', $module));

            $this->repository()->hasPendingLegacyUpgrade($module);
        } finally {
            chmod($upgradeDirectory, 0755);
        }
    }

    public function testListsTheInstalledModulesByName(): void
    {
        $this->install($this->module('second'), '24.10.0');
        $this->install($this->module('first'), '24.10.0');

        $installed = array_values(array_filter(
            $this->repository()->findInstalledModules(),
            fn (string $module): bool => str_starts_with($module, $this->tag),
        ));

        self::assertSame([$this->module('first'), $this->module('second')], $installed);
    }

    /**
     * Without the DAMA transaction: its read would hold a metadata lock on the table until the next test, blocking the drop.
     */
    #[SkipDatabaseRollback]
    public function testCountsTheExecutedMigrationsOfAModuleAndNoneBeforeItsFirstRun(): void
    {
        $this->recordExecutedMigrations(self::FIXTURE_MODULE, ['CentreonLauncherFixture\Migrations\Version20260101000001']);

        try {
            self::assertSame(1, $this->repository()->countExecutedMigrations(self::FIXTURE_MODULE));
            self::assertSame(0, $this->repository()->countExecutedMigrations($this->module('never-run')));
        } finally {
            $this->dropMetadataTable(self::FIXTURE_MODULE);
        }
    }

    private function repository(): LegacyModuleRepository
    {
        return new LegacyModuleRepository(new Container(), $this->connection, $this->modulesDir);
    }

    private function module(string $name): string
    {
        return $this->tag . '-' . $name;
    }

    private function install(string $module, string $release): void
    {
        $this->connection->insert('modules_informations', ['name' => $module, 'rname' => $module, 'mod_release' => $release]);
    }

    /**
     * Through the engine, on a connection of its own: the metadata table is created as a module first run does.
     *
     * @param list<string> $versions
     */
    private function recordExecutedMigrations(string $module, array $versions): void
    {
        $this->dropMetadataTable($module);
        $this->withMigrationFactory($module, true, static function (DependencyFactory $factory) use ($versions): void {
            foreach ($versions as $version) {
                $factory->getMetadataStorage()->complete(new ExecutionResult(new Version($version), Direction::UP, new \DateTimeImmutable()));
            }
        });
    }

    private function dropMetadataTable(string $module): void
    {
        $this->withMigrationFactory($module, false, static function (DependencyFactory $factory) use ($module): void {
            $connection = $factory->getConnection();
            $connection->executeStatement('DROP TABLE IF EXISTS ' . $connection->quoteSingleIdentifier(MigrationSetRegistry::table(MigrationSet::module($module))));
        });
    }

    /**
     * @param \Closure(DependencyFactory): void $use
     */
    private function withMigrationFactory(string $module, bool $initialize, \Closure $use): void
    {
        $connections = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ConnectionRegistry::class, $connections);
        $set = MigrationSet::module($module);
        $provider = new MigrationFactoryProvider($connections, new NullLogger(), '26.12.0');
        $factory = $provider->create($set, (new MigrationSetRegistry('/nonexistent', self::FIXTURE_MODULES_DIR, new NullLogger()))->configuration($set), $set->migrationStep(), $initialize);

        try {
            $use($factory);
        } finally {
            $provider->release($factory);
        }
    }

    /**
     * @param list<string> $upgradeDirectories
     */
    private function writeModule(string $module, ?string $codeRelease, array $upgradeDirectories): void
    {
        $filesystem = new Filesystem();
        $moduleDirectory = $this->modulesDir . '/' . $module;
        $configuration = $codeRelease === null ? [] : ['mod_release' => $codeRelease];
        $filesystem->dumpFile($moduleDirectory . '/conf.php', sprintf('<?php $module_conf[%s] = %s;', var_export($module, true), var_export($configuration, true)));
        foreach ($upgradeDirectories as $upgradeDirectory) {
            $filesystem->mkdir($moduleDirectory . '/upgrade/' . $upgradeDirectory);
        }
    }
}
