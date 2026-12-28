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

namespace App\Upgrade\Infrastructure\Doctrine;

use App\Upgrade\Infrastructure\Migration\DdlMigration;
use App\Upgrade\Infrastructure\Migration\DmlMigration;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Version\MigrationFactory;
use Psr\Log\LoggerInterface;

/**
 * Instantiates the migrations as Doctrine does, giving them the name of the real-time database, resolved only when a migration uses it.
 */
final readonly class RealtimeDatabaseMigrationFactory implements MigrationFactory
{
    /**
     * @param \Closure(): string $realtimeDatabase
     */
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
        private \Closure $realtimeDatabase,
    ) {
    }

    /**
     * @throws \LogicException
     */
    public function createVersion(string $migrationClassName): AbstractMigration
    {
        $migration = new $migrationClassName($this->connection, $this->logger);
        // Refused before by the conventions check of the engine.
        if (! $migration instanceof DdlMigration && ! $migration instanceof DmlMigration) {
            throw new \LogicException(sprintf('The migration "%s" must extend DdlMigration or DmlMigration.', $migrationClassName));
        }
        $migration->setRealtimeDatabase($this->realtimeDatabase);

        return $migration;
    }
}
