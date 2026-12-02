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

namespace CentreonLegacy\Core\Module;

use Adaptation\Database\Connection\Collection\QueryParameters;
use Centreon\Test\Mock\CentreonDB;
use Centreon\Test\Mock\DependencyInjector\ConfigurationDBProvider;
use Centreon\Test\Mock\DependencyInjector\FilesystemProvider;
use Centreon\Test\Mock\DependencyInjector\ServiceContainer;
use CentreonLegacy\Core\Migration\MigrationLauncher;
use CentreonLegacy\ServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Pimple\Psr11\Container;
use Tests\CentreonLegacy\Core\Module\Double\InMemoryOptionsConnection;

class InstallerTest extends \PHPUnit\Framework\TestCase
{
    private $container;

    private $db;

    private $information;

    private $utils;

    private InMemoryOptionsConnection $options;

    /** @var array<string, mixed>|false the modules_informations row of the module */
    private array|false $installedInformation = false;

    public function setUp(): void
    {
        $this->container = new ServiceContainer();

        // Records the statements forgetting a previous upgrade history.
        $this->db = new class () extends CentreonDB {
            /** @var list<string> */
            public array $executedStatements = [];

            public function executeStatement(string $query, ?QueryParameters $queryParameters = null): int
            {
                $this->executedStatements[] = $query;

                return 0;
            }
        };
        $this->options = new InMemoryOptionsConnection();
        $this->container[ServiceProvider::CENTREON_LEGACY_MODULE_UPGRADE_PROGRESS] = new ModuleUpgradeProgressRepository($this->options);

        $configuration = ['name' => 'my-module', 'rname' => 'my-module', 'mod_release' => '1.0.0', 'is_removeable' => 1, 'infos' => 'my module for unit test', 'author' => 'unit test', 'svc_tools' => null, 'host_tools' => null];
        $this->information = $this->getMockBuilder(Information::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getConfiguration', 'getInstalledInformation'])
            ->getMock();

        $this->information->expects($this->any())
            ->method('getConfiguration')
            ->willReturn($configuration);
        $this->information->method('getInstalledInformation')->willReturnCallback(fn (): array|false => $this->installedInformation);

        $this->utils = $this->getMockBuilder(\CentreonLegacy\Core\Utils\Utils::class)
            ->disableOriginalConstructor()
            ->getMock();
    }

    public function tearDown(): void
    {
        $this->container->terminate();
        $this->container = null;
    }

    public function testInstall(): void
    {
        $filesystem = $this->getMockBuilder(\Symfony\Component\Filesystem\Filesystem::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['exists'])
            ->getMock();
        $filesystem->expects($this->any())
            ->method('exists')
            ->willReturn(true);
        $this->container->registerProvider(new FilesystemProvider($filesystem));

        $query = 'INSERT INTO modules_informations '
            . '(`name` , `rname` , `mod_release` , `is_removeable` , `infos` , `author` , '
            . '`svc_tools`, `host_tools`)'
            . 'VALUES ( :name , :rname , :mod_release , :is_removeable , :infos , :author , '
            . ':svc_tools , :host_tools )';
        $this->db->addResultSet(
            $query,
            []
        );
        $this->db->addResultSet(
            'SELECT MAX(id) as id FROM modules_informations',
            [['id' => 1]]
        );

        $this->container->registerProvider(new ConfigurationDBProvider($this->db));

        // Migrations last: a failure only leaves them pending.
        $journal = new \ArrayObject();
        $this->utils->method('executePhpFile')->willReturnCallback(static function (string $file) use ($journal): void {
            $journal[] = basename($file);
        });
        $this->utils->method('executeSqlFile')->willReturnCallback(static function (string $file) use ($journal): void {
            $journal[] = basename($file);
        });
        $migrationLauncher = $this->createMock(MigrationLauncher::class);
        $migrationLauncher->expects($this->once())
            ->method('migrate')
            ->with('my-module')
            ->willReturnCallback(static function () use ($journal): void {
                $journal[] = 'migrations';
            });
        $this->container[ServiceProvider::CENTREON_LEGACY_MIGRATION_LAUNCHER] = $migrationLauncher;

        $installer = new Installer(new Container($this->container), $this->information, 'my-module', $this->utils);
        $id = $installer->install();

        $this->assertEquals($id, 1);
        $this->assertSame(['install.pre.php', 'install.sql', 'install.php', 'migrations'], $journal->getArrayCopy());
    }

    public function testInstallForgetsTheHistoryARemovalLeftBehind(): void
    {
        // Kept, it would make the migrations of the new installation look executed.
        (new ModuleUpgradeProgressRepository($this->options))->save('my-module', '1.0.1', ['pre' => true, 'sql' => 1, 'checksum' => '']);
        $this->registerAnInstallableModule();
        $this->container[ServiceProvider::CENTREON_LEGACY_MIGRATION_LAUNCHER] = $this->createMock(MigrationLauncher::class);
        // Forgotten after the scripts, it would drop the history of the migrations they are followed by.
        $statementsBeforeTheScripts = new \ArrayObject();
        $this->utils->method('executePhpFile')->willReturnCallback(function () use ($statementsBeforeTheScripts): void {
            $statementsBeforeTheScripts[] = $this->db->executedStatements;
        });

        (new Installer(new Container($this->container), $this->information, 'my-module', $this->utils))->install();

        $this->assertSame([], $this->options->rows);
        $this->assertSame(['DROP TABLE IF EXISTS `doctrine_migration_versions_my_module`'], $this->db->executedStatements);
        $this->assertSame(['DROP TABLE IF EXISTS `doctrine_migration_versions_my_module`'], $statementsBeforeTheScripts[0]);
    }

    public function testReinstallingAnInstalledModuleKeepsItsHistory(): void
    {
        // The installation wizard installs the modules it is sent, installed or not.
        $this->installedInformation = ['id' => 1, 'name' => 'my-module'];
        (new ModuleUpgradeProgressRepository($this->options))->save('my-module', '1.0.1', ['pre' => true, 'sql' => 1, 'checksum' => '']);
        $this->registerAnInstallableModule();
        $this->container[ServiceProvider::CENTREON_LEGACY_MIGRATION_LAUNCHER] = $this->createMock(MigrationLauncher::class);

        (new Installer(new Container($this->container), $this->information, 'my-module', $this->utils))->install();

        $this->assertCount(1, $this->options->rows);
        $this->assertSame([], $this->db->executedStatements);
    }

    public function testAFailingMigrationFailsTheInstallation(): void
    {
        $this->registerAnInstallableModule();
        $migrationLauncher = $this->createMock(MigrationLauncher::class);
        $migrationLauncher->method('migrate')->willThrowException(new \RuntimeException('Version20260101000001 failed'));
        $this->container[ServiceProvider::CENTREON_LEGACY_MIGRATION_LAUNCHER] = $migrationLauncher;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Version20260101000001 failed');

        (new Installer(new Container($this->container), $this->information, 'my-module', $this->utils))->install();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideModuleNames(): iterable
    {
        yield 'a supported name' => ['my-module'];

        yield 'a name migrations could not run under' => ['centreon_foo'];
    }

    #[DataProvider('provideModuleNames')]
    public function testInstallWithoutMigrationsDirectoryDoesNotLaunchThem(string $moduleName): void
    {
        $filesystem = $this->createMock(\Symfony\Component\Filesystem\Filesystem::class);
        $filesystem->method('exists')->willReturnCallback(static fn (string $file): bool => ! str_ends_with($file, '/migrations'));
        $this->container->registerProvider(new FilesystemProvider($filesystem));
        $this->db->addResultSet(
            'INSERT INTO modules_informations '
            . '(`name` , `rname` , `mod_release` , `is_removeable` , `infos` , `author` , '
            . '`svc_tools`, `host_tools`)'
            . 'VALUES ( :name , :rname , :mod_release , :is_removeable , :infos , :author , '
            . ':svc_tools , :host_tools )',
            []
        );
        $this->db->addResultSet('SELECT MAX(id) as id FROM modules_informations', [['id' => 1]]);
        $this->container->registerProvider(new ConfigurationDBProvider($this->db));
        $migrationLauncher = $this->createMock(MigrationLauncher::class);
        $migrationLauncher->expects($this->never())->method('migrate');
        $this->container[ServiceProvider::CENTREON_LEGACY_MIGRATION_LAUNCHER] = $migrationLauncher;

        $this->assertEquals(1, (new Installer(new Container($this->container), $this->information, $moduleName, $this->utils))->install());
    }

    public function testRefusesAModuleShippingMigrationsUnderAnUnsupportedNameBeforeAnyScript(): void
    {
        $filesystem = $this->createMock(\Symfony\Component\Filesystem\Filesystem::class);
        $filesystem->method('exists')->willReturn(true);
        $this->container->registerProvider(new FilesystemProvider($filesystem));
        // No query registered: inserting the module would throw.
        $this->container->registerProvider(new ConfigurationDBProvider($this->db));
        $this->utils->expects($this->never())->method('executeSqlFile');
        $this->utils->expects($this->never())->method('executePhpFile');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The module "centreon_foo" ships migrations');

        (new Installer(new Container($this->container), $this->information, 'centreon_foo', $this->utils))->install();
    }

    private function registerAnInstallableModule(): void
    {
        $filesystem = $this->createMock(\Symfony\Component\Filesystem\Filesystem::class);
        $filesystem->method('exists')->willReturn(true);
        $this->container->registerProvider(new FilesystemProvider($filesystem));
        $this->db->addResultSet(
            'INSERT INTO modules_informations '
            . '(`name` , `rname` , `mod_release` , `is_removeable` , `infos` , `author` , '
            . '`svc_tools`, `host_tools`)'
            . 'VALUES ( :name , :rname , :mod_release , :is_removeable , :infos , :author , '
            . ':svc_tools , :host_tools )',
            []
        );
        $this->db->addResultSet('SELECT MAX(id) as id FROM modules_informations', [['id' => 1]]);
        $this->container->registerProvider(new ConfigurationDBProvider($this->db));
    }
}
