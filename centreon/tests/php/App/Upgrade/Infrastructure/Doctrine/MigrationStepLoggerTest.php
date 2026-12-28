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

use App\Upgrade\Infrastructure\Doctrine\MigrationStepLogger;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Event\MigrationsVersionEventArgs;
use Doctrine\Migrations\Metadata\MigrationPlan;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\Shared\Infrastructure\Legacy\Double\RecordingLogger;

final class MigrationStepLoggerTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function directions(): iterable
    {
        yield 'migrate' => ['migrated'];

        yield 'rollback' => ['reverted'];
    }

    #[DataProvider('directions')]
    public function testKeepsTheLineEndingAMigrationRunningUntilItsCommit(string $direction): void
    {
        $logger = new RecordingLogger();

        (new MigrationStepLogger($logger, '26.12.0', 'migrations:realtime'))->info(
            'Migration {version} {direction} (took {time}ms, used {memory} memory)',
            ['version' => 'Centreon\Migrations\Realtime\Version20261201000000', 'time' => 12.5, 'memory' => '2M', 'direction' => $direction],
        );

        self::assertSame(
            [
                'level' => 'info',
                'message' => 'Migration Centreon\Migrations\Realtime\Version20261201000000 ' . $direction . ' (took 12.5ms, used 2M memory)',
                'context' => [
                    'memory' => '2M',
                    'direction' => $direction,
                    'migration_version' => 'Centreon\Migrations\Realtime\Version20261201000000',
                    'duration_ms' => 13,
                    'event' => 'upgrade.migration',
                    'status' => 'running',
                    'version' => '26.12.0',
                    'step' => 'migrations:realtime',
                ],
            ],
            $logger->lastRecord(),
        );
    }

    #[DataProvider('directions')]
    public function testMarksAMigrationCompletedOnceDoctrineCommittedIt(string $direction): void
    {
        $logger = new RecordingLogger();
        $stepLogger = new MigrationStepLogger($logger, '26.12.0', 'migrations:realtime');
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $migration = new class ($connection, $stepLogger) extends AbstractMigration {
            public function up(Schema $schema): void
            {
            }
        };
        $version = new Version('Centreon\Migrations\Realtime\Version20261201000000');
        $plan = new MigrationPlan($version, $migration, $direction === 'migrated' ? Direction::UP : Direction::DOWN);
        $result = new ExecutionResult($version);
        $result->setTime(0.0125);

        $plan->markAsExecuted($result);

        $stepLogger->onMigrationsVersionExecuted(new MigrationsVersionEventArgs($connection, $plan, new MigratorConfiguration()));

        self::assertSame(
            [
                'level' => 'info',
                'message' => 'Migration Centreon\Migrations\Realtime\Version20261201000000 ' . $direction . ': committed',
                'context' => [
                    'migration_version' => 'Centreon\Migrations\Realtime\Version20261201000000',
                    'direction' => $direction,
                    'duration_ms' => 13,
                    'event' => 'upgrade.migration',
                    'status' => 'completed',
                    'version' => '26.12.0',
                    'step' => 'migrations:realtime',
                ],
            ],
            $logger->lastRecord(),
        );
    }

    public function testKeepsTheOtherDoctrineLinesRunningWithTheirDurationInMilliseconds(): void
    {
        $logger = new RecordingLogger();

        (new MigrationStepLogger($logger, '26.12.0', 'migrations:realtime'))->notice('Query took {duration}ms', ['duration' => 4]);

        $record = $logger->lastRecord();
        self::assertNotNull($record);
        self::assertSame('Query took 4ms', $record['message']);
        self::assertSame(['duration_ms' => 4, 'status' => 'running'], array_intersect_key($record['context'], ['duration_ms' => 0, 'duration' => 0, 'status' => 0]));
    }

    public function testMarksAnErrorAsAFailure(): void
    {
        $logger = new RecordingLogger();

        (new MigrationStepLogger($logger, '26.12.0', 'migrations_rollback:configuration'))->error('Migration {version} failed', ['version' => 'Version1']);

        self::assertSame('failure', $logger->lastRecord()['context']['status'] ?? null);
        self::assertSame('Migration Version1 failed', $logger->lastRecord()['message']);
    }

    public function testNeverMarksAFailedLineAsCompleted(): void
    {
        $logger = new RecordingLogger();

        (new MigrationStepLogger($logger, '26.12.0', 'migrations:configuration'))->error('Migration {version} {direction}', ['version' => 'Version1', 'direction' => 'migrated']);

        self::assertSame('failure', $logger->lastRecord()['context']['status'] ?? null);
    }

    public function testKeepsTheReasonOfASkipAndMarksItAsAFailure(): void
    {
        $logger = new RecordingLogger();
        $stepLogger = new MigrationStepLogger($logger, '26.12.0', 'migrations_rollback:configuration');

        $stepLogger->notice('Migration {version} skipped during {state}. Reason: "{reason}"', ['version' => 'Version1', 'reason' => 'Irreversible', 'state' => 'Execution']);

        self::assertSame('failure', $logger->lastRecord()['context']['status'] ?? null);
        self::assertSame('Irreversible', $stepLogger->skipReason('Version1'));
        self::assertNull($stepLogger->skipReason('Version2'));
    }

    public function testKeepsOnlyTheWarningsOfTheMigrations(): void
    {
        $stepLogger = new MigrationStepLogger(new RecordingLogger(), '26.12.0', 'migrations:configuration');
        $migration = new class (DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $stepLogger) extends AbstractMigration {
            public function up(Schema $schema): void
            {
            }
        };

        $stepLogger->warning('2 rows were left out', ['migration' => $migration]);
        $stepLogger->warning('Migration {version} was executed but did not result in any SQL statements.', ['version' => 'Version1']);
        $stepLogger->info('Not a warning', ['migration' => $migration]);

        self::assertSame([$migration::class . ': 2 rows were left out'], $stepLogger->warnings());
    }

    public function testNamesTheMigrationThatWritesALineByItsClassOnly(): void
    {
        $logger = new RecordingLogger();
        $stepLogger = new MigrationStepLogger($logger, '26.12.0', 'migrations:configuration');
        $migration = new class (DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $stepLogger) extends AbstractMigration {
            public function up(Schema $schema): void
            {
            }
        };

        $stepLogger->notice('The hosts were already migrated', ['migration' => $migration]);

        $context = $logger->lastRecord()['context'] ?? [];
        self::assertArrayNotHasKey('migration', $context);
        self::assertSame($migration::class, $context['migration_version'] ?? null);
    }
}
