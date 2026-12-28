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
use App\Upgrade\Infrastructure\Doctrine\MigrationFactoryProvider;
use App\Upgrade\Infrastructure\Doctrine\MigrationSetConfiguration;
use App\Upgrade\Infrastructure\Doctrine\MigrationSetRegistry;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\App\Upgrade\Infrastructure\Double\NamedConnectionRegistry;

final class MigrationFactoryProviderTest extends TestCase
{
    public function testReadsTheHistoryOfASetWithoutARealtimeDatabase(): void
    {
        $provider = new MigrationFactoryProvider(
            new NamedConnectionRegistry([
                'default' => DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
                'realtime' => DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
            ]),
            new NullLogger(),
            '26.12.0',
        );

        self::assertSame(
            [],
            $provider->executedVersions(new MigrationSetConfiguration('default', 'Fixture\Migrations', __DIR__, 'doctrine_migration_versions_fixture'), 'step'),
            'Only a migration reaching the real-time tables needs it',
        );
    }

    public function testAMigrationReachingTheRealtimeTablesFailsWhenTheRealtimeConnectionNamesNoDatabase(): void
    {
        $provider = new MigrationFactoryProvider(
            new NamedConnectionRegistry([
                'default' => DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
                'realtime' => DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
            ]),
            new NullLogger(),
            '26.12.0',
        );
        $set = MigrationSet::module('realtime-tables');
        $factory = $provider->create($set, (new MigrationSetRegistry('/nonexistent', __DIR__ . '/Fixtures/modules', new NullLogger()))->configuration($set), 'step', initialize: false);

        try {
            $migration = $factory->getMigrationRepository()->getMigration(new Version(\RealtimeTables\Migrations\Version20260101000001::class))->getMigration();

            $this->expectException(\LogicException::class);
            $this->expectExceptionMessage('The "realtime" connection names no database.');

            $migration->up(new Schema());
        } finally {
            $provider->release($factory);
        }
    }
}
