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

namespace Tests\Core\Integration\Upgrade;

use Adaptation\Database\Connection\Adapter\Dbal\DbalConnectionAdapter;
use Adaptation\Database\Connection\ConnectionInterface;
use Adaptation\Database\Connection\Model\ConnectionConfig;
use Adaptation\Log\LoggerUpgrade;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Statement;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Webmozart\Assert\Assert;

/**
 * Runs the upgrade script of the next version against the test database, to check how it moves the Images menu
 * to Administration > Images. The test holds a transaction it rolls back, and a nested one the script commits or
 * rolls back as on a real upgrade, so nothing stays in the database.
 */
final class UpdateNextImagesMenuIntegrationTest extends TestCase
{
    private const SCRIPT = __DIR__ . '/../../../../../www/install/php/Update-next.php';
    private const IMAGES_TOPOLOGY_ID = 178;
    private const MEDIA_HEADER_TOPOLOGY_ID = 177;

    private Connection $connection;

    /** @var list<string> the upgrade log messages */
    private array $logs = [];

    protected function setUp(): void
    {
        $this->connection = self::connect();
        $this->connection->beginTransaction();

        $spy = new class ($this->logs) extends AbstractLogger {
            /**
             * @param list<string> $messages
             */
            public function __construct(private array &$messages)
            {
            }

            /**
             * @param array<string, mixed> $context
             * @param mixed $level
             */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };
        $reflection = new \ReflectionClass(LoggerUpgrade::class);
        $facade = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('logger')->setValue($facade, $spy);
        $reflection->getProperty('instance')->setValue(null, $facade);

        $this->restoreTheMenuAsBeforeTheUpgrade();
    }

    protected function tearDown(): void
    {
        (new \ReflectionClass(LoggerUpgrade::class))->getProperty('instance')->setValue(null, null);
        while ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $this->connection->close();
        parent::tearDown();
    }

    public function testItMovesTheImagesMenuRightBelowExtensions(): void
    {
        $contactId = $this->insertContact(defaultPage: 50102);

        $this->runUpgrade();

        self::assertSame(
            ['topology_parent' => 5, 'topology_page' => 511, 'topology_group' => 1, 'topology_order' => 10, 'topology_url' => '/administration/images', 'topology_url_opt' => null, 'is_react' => '1'],
            $this->imagesMenu(),
        );
        self::assertSame([11, 12], [$this->orderOf(509), $this->orderOf(508)]);
        self::assertFalse($this->mediaHeaderExists());
        self::assertSame(511, $this->defaultPageOf($contactId));
        self::assertContains('Moved the Images menu to Administration > Images (page 511)', $this->logs);
    }

    public function testRunningItAgainChangesNothing(): void
    {
        $this->runUpgrade();
        $this->logs = [];

        $this->runUpgrade();

        self::assertSame(511, $this->imagesMenu()['topology_page']);
        self::assertSame([11, 12], [$this->orderOf(509), $this->orderOf(508)]);
        self::assertContains('The Images menu is already in Administration > Images', $this->logs);
        self::assertContains('The Authentication menu (page 509) is already at order 11', $this->logs);
        self::assertContains('The Logs menu (page 508) is already at order 12', $this->logs);
        self::assertContains('The Media group of Administration > Parameters is already removed', $this->logs);
    }

    public function testItStopsWhenPage511IsUsedByAnotherMenu(): void
    {
        $this->connection->insert('topology', [
            'topology_name' => 'Customize Centreon',
            'topology_parent' => 5,
            'topology_page' => 511,
            'topology_group' => 1,
            'topology_order' => 20,
            'topology_url' => '/administration/customize-centreon',
            'is_react' => '1',
        ]);
        $contactId = $this->insertContact(defaultPage: 50102);

        try {
            $this->runUpgrade();
            self::fail('The upgrade must stop when page 511 is taken.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Unable to move the Images menu to Administration > Images', $exception->getMessage());
        }

        self::assertSame(50102, $this->imagesMenu()['topology_page']);
        self::assertSame([10, 11], [$this->orderOf(509), $this->orderOf(508)]);
        self::assertTrue($this->mediaHeaderExists());
        self::assertSame(50102, $this->defaultPageOf($contactId));
    }

    public function testItStopsWhenBothTheFormerAndTheNewImagesMenusExist(): void
    {
        $this->connection->insert('topology', [
            'topology_name' => 'Images',
            'topology_parent' => 5,
            'topology_page' => 511,
            'topology_group' => 1,
            'topology_order' => 10,
            'topology_url' => '/administration/images',
            'is_react' => '1',
        ]);

        try {
            $this->runUpgrade();
            self::fail('The upgrade must stop rather than create a second page 511.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Unable to move the Images menu to Administration > Images', $exception->getMessage());
            self::assertStringContainsString('page 50102', (string) $exception->getPrevious()?->getMessage());
        }

        self::assertSame(1, $this->countMenusOfPage(511));
        self::assertSame(50102, $this->imagesMenu()['topology_page']);
    }

    public function testAMissingFormerMenuStillEndsWithAnImagesMenu(): void
    {
        $this->setRemote(false);
        $this->connection->delete('topology', ['topology_id' => self::IMAGES_TOPOLOGY_ID]);

        $this->runUpgrade();

        self::assertSame(1, $this->countMenusOfPage(511));
        self::assertSame(
            ['topology_parent' => 5, 'topology_group' => 1, 'topology_order' => 10, 'topology_url' => '/administration/images', 'topology_show' => '1', 'is_react' => '1'],
            $this->connection->fetchAssociative(
                'SELECT topology_parent, topology_group, topology_order, topology_url, topology_show, is_react FROM topology WHERE topology_page = 511',
            ),
        );
        self::assertContains(
            'The Images menu (page 50102) is missing: Administration > Images (page 511) was created, grant it in the menu access rules',
            $this->logs,
        );

        $this->logs = [];
        $this->runUpgrade();

        self::assertSame(1, $this->countMenusOfPage(511));
        self::assertContains('The Images menu is already in Administration > Images', $this->logs);
    }

    public function testTheImagesMenuCreatedOnARemoteServerIsHidden(): void
    {
        $this->setRemote(true);
        $this->connection->delete('topology', ['topology_id' => self::IMAGES_TOPOLOGY_ID]);

        $this->runUpgrade();

        self::assertSame('0', $this->connection->fetchOne('SELECT topology_show FROM topology WHERE topology_page = 511'));
        self::assertContains(
            'The Images menu (page 50102) is missing: Administration > Images (page 511) was created hidden, as on any remote server',
            $this->logs,
        );
    }

    public function testItWarnsAboutTheImageFoldersOfUnsupportedNames(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => 'cisco.v2', 'dir_alias' => 'cisco.v2']);
        $unsupportedId = (int) $this->connection->lastInsertId();
        $this->connection->insert('view_img_dir', ['dir_name' => 'my icons', 'dir_alias' => 'my_icons']);
        $renamedId = (int) $this->connection->lastInsertId();

        $this->runUpgrade();

        $warnings = array_values(array_filter($this->logs, static fn (string $log): bool => str_contains($log, 'image folders are hidden')));
        self::assertCount(1, $warnings);
        self::assertMatchesRegularExpression('/dir_id: \[(.*, )?' . $unsupportedId . '(, .*)?\]/', $warnings[0]);
        self::assertDoesNotMatchRegularExpression('/[\[ ]' . $renamedId . '[,\]]/', $warnings[0], 'A folder whose directory is supported is shown under its directory name.');
        self::assertSame('cisco.v2', $this->connection->fetchOne('SELECT dir_alias FROM view_img_dir WHERE dir_id = ?', [$unsupportedId]));
    }

    public function testAFailedLookForUnsupportedFolderNamesIsAWarningAndTheUpgradeGoesOn(): void
    {
        $this->connection->rollBack();
        $this->connection->close();
        $this->connection = self::connectRefusingRegexp();
        $this->connection->beginTransaction();
        $this->restoreTheMenuAsBeforeTheUpgrade();

        $this->runUpgrade();

        self::assertContains('Unable to look for the image folders of unsupported names: skipped', $this->logs);
        self::assertSame(511, $this->imagesMenu()['topology_page'], 'The other actions ran.');
        self::assertContains('Upgrade script for version xx.xx.x completed', $this->logs);
    }

    public function testAMissingRemoteFlagCreatesAShownMenu(): void
    {
        $this->connection->delete('informations', ['`key`' => 'isRemote']);
        $this->connection->delete('topology', ['topology_id' => self::IMAGES_TOPOLOGY_ID]);

        $this->runUpgrade();

        self::assertSame('1', $this->connection->fetchOne('SELECT topology_show FROM topology WHERE topology_page = 511'));
    }

    public function testItKeepsTheOrdersAnAdministratorChanged(): void
    {
        $this->connection->update('topology', ['topology_order' => 30], ['topology_page' => 509]);
        $this->connection->update('topology', ['topology_order' => 40], ['topology_page' => 508]);

        $this->runUpgrade();

        self::assertSame([30, 40], [$this->orderOf(509), $this->orderOf(508)]);
        self::assertContains('The Authentication menu (page 509) keeps its custom order 30', $this->logs);
    }

    public function testItKeepsTheMediaHeaderWhenAnotherPageRemainsInItsGroup(): void
    {
        $this->connection->insert('topology', [
            'topology_name' => 'Module images',
            'topology_parent' => 501,
            'topology_page' => 50199,
            'topology_group' => 11,
            'topology_order' => 20,
            'topology_url' => './modules/x/images.php',
        ]);

        $this->runUpgrade();

        self::assertTrue($this->mediaHeaderExists());
        self::assertContains('The Media group of Administration > Parameters still holds 1 menus: it is kept', $this->logs);
    }

    private static function connect(?Configuration $configuration = null): Connection
    {
        return DriverManager::getConnection([
            'driver' => 'pdo_mysql',
            'host' => self::env('hostCentreon'),
            'port' => (int) self::env('port'),
            'user' => self::env('user'),
            'password' => self::env('password'),
            'dbname' => self::env('db'),
            'charset' => 'utf8mb4',
        ], $configuration);
    }

    /**
     * A connection whose REGEXP queries fail, as on a database whose regular expression library refuses the pattern.
     */
    private static function connectRefusingRegexp(): Connection
    {
        $middleware = new class () implements Middleware {
            public function wrap(Driver $driver): Driver
            {
                return new class ($driver) extends AbstractDriverMiddleware {
                    public function connect(#[\SensitiveParameter] array $params): DriverConnection
                    {
                        return new class (parent::connect($params)) extends AbstractConnectionMiddleware {
                            public function prepare(string $sql): Statement
                            {
                                if (str_contains($sql, 'REGEXP')) {
                                    throw new \RuntimeException('REGEXP refused');
                                }

                                return parent::prepare($sql);
                            }
                        };
                    }
                };
            }
        };

        return self::connect((new Configuration())->setMiddlewares([$middleware]));
    }

    private function runUpgrade(): void
    {
        // the script then finds a transaction open and leaves the outer one to the test
        $this->connection->beginTransaction();
        $params = $this->connection->getParams();
        $pearDB = DbalConnectionAdapter::createFromDbalConnection(
            $this->connection,
            new ConnectionConfig(
                host: (string) ($params['host'] ?? ''),
                user: (string) ($params['user'] ?? ''),
                password: (string) ($params['password'] ?? ''),
                databaseNameConfiguration: (string) ($params['dbname'] ?? ''),
                databaseNameRealTime: '',
            ),
        );

        $this->includeScript($pearDB);
    }

    /**
     * The script reads the connection from the variables of the scope it is included in.
     */
    private function includeScript(ConnectionInterface $pearDB): void
    {
        $pearDBO = $pearDB;

        require self::SCRIPT;
    }

    private static function env(string $name): string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        Assert::string($value, "The {$name} variable of the test database is not set.");

        return $value;
    }

    private function restoreTheMenuAsBeforeTheUpgrade(): void
    {
        $this->connection->update('topology', [
            'topology_parent' => 501,
            'topology_page' => 50102,
            'topology_group' => 11,
            'topology_order' => 10,
            'topology_url' => './include/options/media/images/images.php',
            'is_react' => '0',
        ], ['topology_id' => self::IMAGES_TOPOLOGY_ID]);
        if (! $this->mediaHeaderExists()) {
            $this->connection->insert('topology', [
                'topology_id' => self::MEDIA_HEADER_TOPOLOGY_ID,
                'topology_name' => 'Media',
                'topology_parent' => 501,
                'topology_order' => 15,
                'topology_group' => 11,
            ]);
        }
        $this->connection->update('topology', ['topology_order' => 10], ['topology_page' => 509]);
        $this->connection->update('topology', ['topology_order' => 11], ['topology_page' => 508]);
    }

    /**
     * @return array<string, mixed>
     */
    private function imagesMenu(): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT topology_parent, topology_page, topology_group, topology_order, topology_url, topology_url_opt, is_react FROM topology WHERE topology_id = ?',
            [self::IMAGES_TOPOLOGY_ID],
        );
        Assert::isArray($row);
        foreach (['topology_parent', 'topology_page', 'topology_group', 'topology_order'] as $column) {
            Assert::integerish($row[$column]);
            $row[$column] = (int) $row[$column];
        }

        return $row;
    }

    private function orderOf(int $page): int
    {
        $order = $this->connection->fetchOne('SELECT topology_order FROM topology WHERE topology_page = ?', [$page]);
        Assert::integerish($order);

        return (int) $order;
    }

    private function setRemote(bool $isRemote): void
    {
        $this->connection->delete('informations', ['`key`' => 'isRemote']);
        $this->connection->insert('informations', ['`key`' => 'isRemote', 'value' => $isRemote ? 'yes' : 'no']);
    }

    private function countMenusOfPage(int $page): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM topology WHERE topology_page = ?', [$page]);
        Assert::integerish($count);

        return (int) $count;
    }

    private function mediaHeaderExists(): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM topology WHERE topology_id = ?', [self::MEDIA_HEADER_TOPOLOGY_ID]) !== false;
    }

    private function insertContact(int $defaultPage): int
    {
        $alias = 'upgrade-' . bin2hex(random_bytes(5));
        $this->connection->insert('contact', [
            'contact_name' => $alias,
            'contact_alias' => $alias,
            'contact_email' => $alias . '@email.com',
            'default_page' => $defaultPage,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function defaultPageOf(int $contactId): int
    {
        $page = $this->connection->fetchOne('SELECT default_page FROM contact WHERE contact_id = ?', [$contactId]);
        Assert::integerish($page);

        return (int) $page;
    }
}
