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

namespace Tests\App\Upgrade\Infrastructure\Doctrine;

use App\Upgrade\Domain\Model\MigrationSet;
use App\Upgrade\Domain\Model\WebMigrationSetEnum;
use App\Upgrade\Infrastructure\Doctrine\MigrationFactoryProvider;
use App\Upgrade\Infrastructure\Doctrine\MigrationRunner;
use App\Upgrade\Infrastructure\Doctrine\MigrationSetRegistry;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\App\Upgrade\Infrastructure\Double\SingleConnectionRegistry;

/**
 * The migrations of the configuration set, on a throwaway database holding the tables they change.
 */
final class ConfigurationMigrationsTest extends TestCase
{
    private const string DATABASE = 'centreon_configuration_migrations_test';
    private const string CONTACT_DECODING = 'Centreon\\Migrations\\Configuration\\Version20261218170003';

    private Connection $connection;

    private MigrationRunner $runner;

    protected function setUp(): void
    {
        $root = DriverManager::getConnection([
            'driver' => 'pdo_mysql',
            'host' => $this->env('hostCentreon'),
            'port' => (int) $this->env('port'),
            'user' => $this->env('rootUser', 'root'),
            'password' => $this->env('rootPassword', $this->env('password')),
        ]);
        $root->executeStatement(sprintf('DROP DATABASE IF EXISTS `%s`', self::DATABASE));
        $root->executeStatement(sprintf('CREATE DATABASE `%s`', self::DATABASE));
        $root->executeStatement(sprintf("GRANT ALL PRIVILEGES ON `%s`.* TO '%s'@'%%'", self::DATABASE, $this->env('user')));
        $root->close();

        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_mysql',
            'host' => $this->env('hostCentreon'),
            'port' => (int) $this->env('port'),
            'user' => $this->env('user'),
            'password' => $this->env('password'),
            'dbname' => self::DATABASE,
        ]);
        $this->connection->executeStatement(
            'CREATE TABLE `contact` (`contact_id` INT PRIMARY KEY, `contact_pager` VARCHAR(1024) DEFAULT NULL, '
            . '`contact_address1` VARCHAR(2048) DEFAULT NULL, `contact_address2` VARCHAR(1024) DEFAULT NULL, '
            . '`contact_address3` VARCHAR(1024) DEFAULT NULL, `contact_address4` VARCHAR(1024) DEFAULT NULL, '
            . '`contact_address5` VARCHAR(1024) DEFAULT NULL, `contact_address6` VARCHAR(1024) DEFAULT NULL)'
        );

        $this->runner = new MigrationRunner(
            new MigrationSetRegistry(dirname(__DIR__, 6), '/nonexistent', new NullLogger()),
            new MigrationFactoryProvider(new SingleConnectionRegistry($this->connection), new NullLogger(), '26.10.0'),
        );
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement(sprintf('DROP DATABASE IF EXISTS `%s`', self::DATABASE));
        $this->connection->close();
    }

    public function testTheContactHtmlEntitiesAreDecodedOnce(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `contact` (`contact_id`, `contact_pager`, `contact_address6`) VALUES '
            . "(1, 'https://example.com/hook?a=1&amp;b=2', NULL), (2, '&amp;lt;', '&quot;quoted&#039;'), (3, 'plain', 'plain')"
        );

        $this->migrate();

        self::assertSame(
            [['https://example.com/hook?a=1&b=2', null], ['&lt;', '"quoted\''], ['plain', 'plain']],
            array_map(array_values(...), $this->connection->fetchAllAssociative('SELECT `contact_pager`, `contact_address6` FROM `contact` ORDER BY `contact_id`')),
        );
    }

    public function testTheUpdateScriptRecordingTheDecodingKeepsItFromRunningAgain(): void
    {
        $this->connection->executeStatement("INSERT INTO `contact` (`contact_id`, `contact_pager`) VALUES (1, 'a&amp;b')");
        foreach ($this->updateScriptStatements() as $statement) {
            $this->connection->executeStatement($statement);
        }

        $this->migrate();

        self::assertSame('a&amp;b', $this->connection->fetchOne('SELECT `contact_pager` FROM `contact`'), 'Recorded as executed, the decoding never runs');
        $status = $this->runner->status(MigrationSet::web(WebMigrationSetEnum::Configuration));
        self::assertNull($status->readError);
        self::assertSame([], $status->pending);
        self::assertCount(1, $status->executed);
    }

    /**
     * The statements Update-next.php runs to record the decoding as an executed migration.
     *
     * @return non-empty-list<string>
     */
    private function updateScriptStatements(): array
    {
        $script = file_get_contents(dirname(__DIR__, 6) . '/www/install/php/Update-next.php');
        self::assertIsString($script);
        self::assertSame(1, preg_match('/(CREATE TABLE IF NOT EXISTS `doctrine_migration_versions` \(.+?\n\s*\))\n/s', $script, $table));
        self::assertSame(1, preg_match("/'(INSERT IGNORE INTO `doctrine_migration_versions` [^']+)'/", $script, $insert));
        self::assertStringContainsString(
            sprintf("QueryParameter::string('version', '%s')", str_replace('\\', '\\\\', self::CONTACT_DECODING)),
            $script,
        );

        return [$table[1], str_replace(':version', $this->connection->quote(self::CONTACT_DECODING), $insert[1])];
    }

    private function migrate(): void
    {
        $this->runner->migrate(MigrationSet::web(WebMigrationSetEnum::Configuration));
    }

    private function env(string $name, string $default = ''): string
    {
        return is_string($_ENV[$name] ?? null) ? $_ENV[$name] : $default;
    }
}
