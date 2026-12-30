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

use App\Upgrade\Infrastructure\Doctrine\RealtimeDatabaseMigrationFactory;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\App\Upgrade\Infrastructure\Double\SqliteConnection;

final class RealtimeDatabaseMigrationFactoryTest extends TestCase
{
    public function testTheMigrationsItCreatesKnowTheRealtimeDatabase(): void
    {
        require_once __DIR__ . '/Fixtures/modules/realtime-tables/migrations/Version20260101000001.php';
        $connection = SqliteConnection::reaching('centreon_storage');

        $migration = (new RealtimeDatabaseMigrationFactory($connection, new NullLogger(), 'centreon_storage'))
            ->createVersion(\RealtimeTables\Migrations\Version20260101000001::class);
        $migration->up(new Schema());

        self::assertSame(
            ['CREATE TABLE IF NOT EXISTS "centreon_storage"."fx_module_realtime" (id INT PRIMARY KEY)'],
            array_map(static fn ($query): string => $query->getStatement(), $migration->getSql()),
        );
    }

    public function testRefusesARealtimeDatabaseItsConnectionCannotReach(): void
    {
        require_once __DIR__ . '/Fixtures/modules/realtime-tables/migrations/Version20260101000001.php';
        $migration = (new RealtimeDatabaseMigrationFactory(SqliteConnection::reaching('centreon'), new NullLogger(), 'centreon_storage'))
            ->createVersion(\RealtimeTables\Migrations\Version20260101000001::class);

        try {
            $migration->up(new Schema());
            self::fail('Expected the migration to be refused');
        } catch (\LogicException $exception) {
            self::assertSame(
                'The migration "RealtimeTables\\Migrations\\Version20260101000001" changes the real-time database "centreon_storage", '
                . 'which its connection cannot reach: the real-time and configuration databases must share a server.',
                $exception->getMessage(),
            );
        }
        self::assertSame([], $migration->getSql());
    }

    public function testRefusesAMigrationWithoutABaseClassOfTheEngine(): void
    {
        require_once __DIR__ . '/Fixtures/invalid-modules/no-base-class/migrations/Version20260101000001.php';
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('must extend DdlMigration or DmlMigration');

        (new RealtimeDatabaseMigrationFactory($connection, new NullLogger(), 'centreon_storage'))
            ->createVersion(\NoBaseClass\Migrations\Version20260101000001::class);
    }
}
