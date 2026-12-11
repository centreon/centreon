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

namespace Centreon\Migrations\Configuration;

use App\Upgrade\Infrastructure\Migration\DdlMigration;
use Doctrine\DBAL\Schema\Schema;

/**
 * Keeps how each saved graph is drawn: its sampling, the way of the whole chart and of each metric.
 *
 * Idempotent: the column is also part of createTables.sql for new platforms.
 */
final class Version20261211090000 extends DdlMigration
{
    public function getDescription(): string
    {
        return 'Add the display column to the performance_saved_graph table';
    }

    public function up(Schema $schema): void
    {
        $this->skipIf($this->hasDisplayColumn(), 'performance_saved_graph.display already exists');

        $this->addSql(
            "ALTER TABLE `performance_saved_graph`
                ADD COLUMN `display` TEXT DEFAULT NULL COMMENT 'JSON: sampling and drawing of the chart and of its metrics'
                AFTER `time_period`"
        );
    }

    public function revert(Schema $schema): void
    {
        $this->skipIf(! $this->hasDisplayColumn(), 'performance_saved_graph.display does not exist');

        $this->addSql('ALTER TABLE `performance_saved_graph` DROP COLUMN `display`');
    }

    private function hasDisplayColumn(): bool
    {
        $count = $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'performance_saved_graph' AND COLUMN_NAME = 'display'"
        );

        return is_numeric($count) && (int) $count > 0;
    }
}
