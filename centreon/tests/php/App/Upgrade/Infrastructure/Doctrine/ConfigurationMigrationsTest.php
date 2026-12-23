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

use App\Upgrade\Domain\Exception\MigrationSetRefusedException;
use App\Upgrade\Domain\Model\MigrationSet;
use App\Upgrade\Domain\Model\WebMigrationSetEnum;
use App\Upgrade\Infrastructure\Doctrine\MigrationFactoryProvider;
use App\Upgrade\Infrastructure\Doctrine\MigrationRunner;
use App\Upgrade\Infrastructure\Doctrine\MigrationSetRegistry;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\App\Shared\Infrastructure\Legacy\Double\RecordingLogger;
use Tests\App\Upgrade\Infrastructure\Double\NamedConnectionRegistry;

/**
 * The migrations of the configuration set, on a throwaway database holding the tables they change.
 */
final class ConfigurationMigrationsTest extends TestCase
{
    private const string DATABASE = 'centreon_configuration_migrations_test';
    private const array GEO_TABLES = ['host' => 'host_id', 'service' => 'service_id', 'hostgroup' => 'hg_id', 'servicegroup' => 'sg_id', 'meta_service' => 'meta_id'];

    private Connection $connection;

    private MigrationRunner $runner;

    private RecordingLogger $logger;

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
        foreach (self::GEO_TABLES as $table => $idColumn) {
            $this->connection->executeStatement(sprintf(
                'CREATE TABLE `%s` (`%s` INT PRIMARY KEY, `geo_coords` VARCHAR(32) DEFAULT NULL%s)',
                $table,
                $idColumn,
                $table === 'host' ? ', `host_snmp_version` VARCHAR(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL' : '',
            ));
        }
        $this->connection->executeStatement(
            'CREATE TABLE `contact` (`contact_id` INT PRIMARY KEY, `contact_pager` VARCHAR(200) DEFAULT NULL, '
            . '`contact_address1` VARCHAR(2048) DEFAULT NULL, `contact_address2` VARCHAR(200) DEFAULT NULL, '
            . '`contact_address3` VARCHAR(200) DEFAULT NULL, `contact_address4` VARCHAR(200) DEFAULT NULL, '
            . '`contact_address5` VARCHAR(200) DEFAULT NULL, `contact_address6` VARCHAR(200) DEFAULT NULL)'
        );

        $this->logger = new RecordingLogger();
        $this->runner = new MigrationRunner(
            new MigrationSetRegistry(dirname(__DIR__, 6), '/nonexistent', new NullLogger()),
            new MigrationFactoryProvider(
                new NamedConnectionRegistry(['default' => $this->connection, 'realtime' => $this->connection]),
                $this->logger,
                '26.12.0',
            ),
        );
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement(sprintf('DROP DATABASE IF EXISTS `%s`', self::DATABASE));
        $this->connection->close();
    }

    public function testTheContactColumnsAreEnlargedButNeverShrunk(): void
    {
        $this->migrate();

        $columns = $this->connection->createSchemaManager()->introspectTableByUnquotedName('contact');
        self::assertSame(1024, $columns->getColumn('contact_pager')->getLength());
        self::assertSame(1024, $columns->getColumn('contact_address6')->getLength());
        self::assertSame(2048, $columns->getColumn('contact_address1')->getLength());
    }

    public function testTheContactColumnsAlreadyEnlargedAreLeftAlone(): void
    {
        $this->connection->executeStatement(
            'ALTER TABLE `contact` MODIFY COLUMN `contact_pager` VARCHAR(1024) DEFAULT NULL, '
            . 'MODIFY COLUMN `contact_address2` LONGTEXT DEFAULT NULL, MODIFY COLUMN `contact_address3` VARCHAR(1024) DEFAULT NULL, '
            . 'MODIFY COLUMN `contact_address4` VARCHAR(1024) DEFAULT NULL, MODIFY COLUMN `contact_address5` VARCHAR(1024) DEFAULT NULL, '
            . 'MODIFY COLUMN `contact_address6` VARCHAR(1024) DEFAULT NULL'
        );

        $this->migrate();

        self::assertContains('The pager and address columns of contacts are already enlarged', array_column($this->logger->records(), 'message'));
        self::assertNull($this->connection->createSchemaManager()->introspectTableByUnquotedName('contact')->getColumn('contact_address2')->getLength());
    }

    public function testTheGeographicCoordinatesAreNormalizedOrCleared(): void
    {
        foreach (self::GEO_TABLES as $table => $idColumn) {
            $this->connection->executeStatement(sprintf("INSERT INTO `%s` (`%s`, `geo_coords`) VALUES (1, '48.85,2.35'), (2, '48.85 , 2.35'), (3, 'Paris'), (4, NULL)", $table, $idColumn));
        }

        $warnings = $this->migrate();

        foreach (self::GEO_TABLES as $table => $idColumn) {
            self::assertSame(
                ['48.85,2.35', '48.85,2.35', null, null],
                $this->connection->fetchFirstColumn(sprintf('SELECT `geo_coords` FROM `%s` ORDER BY `%s`', $table, $idColumn)),
                $table,
            );
            self::assertContains(sprintf('Centreon\\Migrations\\Configuration\\Version20261218170001: Cleared 1 invalid geographic coordinates of the %s table (%s: [3])', $table, $idColumn), $warnings);
        }
    }

    public function testTheHostSnmpVersionsAreNormalizedOrReset(): void
    {
        $this->connection->executeStatement("INSERT INTO `host` (`host_id`, `host_snmp_version`) VALUES (1, '2c'), (2, '2C '), (3, 'v9'), (4, NULL), (5, '0'), (6, '2ç')");

        $warnings = $this->migrate();

        self::assertSame(['2c', '2c', null, null, null, null], $this->connection->fetchFirstColumn('SELECT `host_snmp_version` FROM `host` ORDER BY `host_id`'));
        self::assertContains("Centreon\\Migrations\\Configuration\\Version20261218170002: Reset 3 invalid SNMP versions of hosts and host templates to NULL (host_id => previous value: [3 => 'v9', 5 => '0', 6 => '2ç'])", $warnings);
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

    public function testALegacyScriptRecordingAMigrationKeepsItFromRunning(): void
    {
        $this->connection->executeStatement("INSERT INTO `contact` (`contact_id`, `contact_pager`) VALUES (1, 'a&amp;b')");
        foreach ($this->guideStatements() as $statement) {
            $this->connection->executeStatement($statement);
        }

        $this->migrate();

        self::assertSame('a&amp;b', $this->connection->fetchOne('SELECT `contact_pager` FROM `contact`'), 'Recorded as executed, the decoding never runs');
        self::assertSame(1024, $this->connection->createSchemaManager()->introspectTableByUnquotedName('contact')->getColumn('contact_pager')->getLength());
        $status = $this->runner->status(MigrationSet::web(WebMigrationSetEnum::Configuration));
        self::assertNull($status->readError);
        self::assertSame([], $status->pending);
        self::assertCount(4, $status->executed);
    }

    public function testAMigrationRecordedButNotShippedBlocksTheSet(): void
    {
        $this->connection->executeStatement($this->guideStatements()[0]);
        $this->connection->insert('doctrine_migration_versions', ['version' => 'Centreon\\Migrations\\Configuration\\Version20000101000000']);

        $this->expectException(MigrationSetRefusedException::class);
        $this->expectExceptionMessage('executed migrations that are not available anymore: Centreon\\Migrations\\Configuration\\Version20000101000000');

        $this->migrate();
    }

    public function testTheMigrationsRollBackWithoutTouchingTheData(): void
    {
        $this->connection->executeStatement("INSERT INTO `host` (`host_id`, `geo_coords`, `host_snmp_version`) VALUES (1, 'Paris', 'v9')");
        $this->connection->executeStatement("INSERT INTO `contact` (`contact_id`, `contact_pager`) VALUES (1, 'a&amp;b')");

        $set = MigrationSet::web(WebMigrationSetEnum::Configuration);
        $this->migrate();

        $this->runner->rollback($set, 'first', $this->runner->planRollback($set, 'first'));

        self::assertSame([null, null], array_values($this->connection->fetchAssociative('SELECT `geo_coords`, `host_snmp_version` FROM `host`') ?: []));
        self::assertSame('a&b', $this->connection->fetchOne('SELECT `contact_pager` FROM `contact`'));
        self::assertSame(1024, $this->connection->createSchemaManager()->introspectTableByUnquotedName('contact')->getColumn('contact_pager')->getLength());
        self::assertSame([], $this->runner->status($set)->executed);
        self::assertContains('The decoded contact values stay: encoding them again would break the URLs passed to the notification commands', array_column($this->logger->records(), 'message'));
    }

    /**
     * The statements of the upgrade guide recording a migration as executed, as a legacy script would copy them.
     *
     * @return non-empty-list<string>
     */
    private function guideStatements(): array
    {
        $guide = file_get_contents(dirname(__DIR__, 6) . '/doc/php/guide/upgrade.md');
        self::assertIsString($guide);
        self::assertSame(1, preg_match('/```sql\n(.+?)```/s', $guide, $matches));
        $statements = array_values(array_filter(array_map(trim(...), explode(";\n", $matches[1])), static fn (string $statement): bool => $statement !== ''));
        self::assertCount(2, $statements);

        return $statements;
    }

    /**
     * @return list<string> the warnings of the run
     */
    private function migrate(): array
    {
        return $this->runner->migrate(MigrationSet::web(WebMigrationSetEnum::Configuration))->warnings;
    }

    private function env(string $name, string $default = ''): string
    {
        return is_string($_ENV[$name] ?? null) ? $_ENV[$name] : $default;
    }
}
