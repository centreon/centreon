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

namespace Tests\App\PlatformStatus\Infrastructure\ApiPlatform\State\Databases;

use Doctrine\DBAL\Connection;
use Tests\App\PlatformStatus\Infrastructure\ApiPlatform\GrantsPlatformStatusTopologyRole;
use Tests\App\Shared\ApiTestCase;

final class DatabasesApiTest extends ApiTestCase
{
    use GrantsPlatformStatusTopologyRole;
    private const ENDPOINT = '/api/administration/databases';

    private Connection $connection;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->tag = bin2hex(random_bytes(4));
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutTheAccessToItsMenu(): void
    {
        $this->loginWithAccessTo(50504, $this->connection, "performance-{$this->tag}");

        $this->request('GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItGivesTheStatusOfTheDatabasesToWhoHasAccessToItsMenu(): void
    {
        $this->loginWithAccessTo(50503, $this->connection, "databases-{$this->tag}");

        $body = $this->request('GET', self::ENDPOINT)->toArray();

        self::assertResponseIsSuccessful();
        self::assertIsArray($body['servers']);
        self::assertNotSame([], $body['servers']);
        self::assertIsArray($body['servers'][0]);
        self::assertContains($body['servers'][0]['engine'], ['MariaDB', 'MySQL', 'Percona Server']);
        self::assertIsString($body['servers'][0]['version']);
        self::assertMatchesRegularExpression('/^\d+\.\d+/', $body['servers'][0]['version']);
        self::assertGreaterThan(0, $body['servers'][0]['connection_count']);
        self::assertGreaterThan(0, $body['servers'][0]['max_connection_count']);
        self::assertGreaterThan(0, $body['servers'][0]['memory_size']);

        self::assertIsArray($body['databases']);
        self::assertSame(['monitoring', 'configuration'], array_column($body['databases'], 'role'));
        [$monitoring, $configuration] = array_column($body['databases'], 'tables');
        self::assertIsArray($monitoring);
        self::assertIsArray($configuration);
        self::assertContains('config', array_column($monitoring, 'name'));
        self::assertContains('topology', array_column($configuration, 'name'));
        self::assertGreaterThan(0, array_sum(array_column($configuration, 'data_size')));
    }

    public function testItGivesTheTablesThatAreToBeSplitByDay(): void
    {
        /** @var Connection $monitoring */
        $monitoring = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $partitionNames = $monitoring->fetchFirstColumn(
            "SELECT PARTITION_NAME FROM information_schema.PARTITIONS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'data_bin' AND PARTITION_NAME IS NOT NULL ORDER BY PARTITION_ORDINAL_POSITION",
        );
        $this->login();

        $tables = $this->request('GET', self::ENDPOINT)->toArray()['partitioned_tables'];

        self::assertIsArray($tables);
        self::assertSame(['data_bin', 'logs', 'log_archive_host', 'log_archive_service'], array_column($tables, 'name'));
        self::assertIsArray($tables[0]);
        self::assertIsArray($tables[0]['partitions']);
        self::assertSame($partitionNames, array_column($tables[0]['partitions'], 'name'));
        self::assertSame($partitionNames === [], $tables[0]['state'] === 'not_partitioned');
        self::assertIsBool($tables[0]['is_cleaning_late']);
    }

    public function testItGivesTheRetentionThatTheCleaningAppliesToEachTable(): void
    {
        /** @var Connection $monitoring */
        $monitoring = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $monitoring->executeStatement('UPDATE config SET len_storage_mysql = 100, archive_retention = 0, reporting_retention = 300');
        $this->login();

        $tables = $this->request('GET', self::ENDPOINT)->toArray()['partitioned_tables'];

        self::assertIsArray($tables);
        self::assertSame(
            ['data_bin' => 100, 'log_archive_host' => 300, 'log_archive_service' => 300],
            array_column($tables, 'retention_in_days', 'name'),
        );
    }
}
