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
final class Version20261211120000 extends DdlMigration
{
    public function getDescription(): string
    {
        return 'Add the custom period columns to the performance_saved_graph table';
    }

    public function up(Schema $schema): void
    {
        $this->skipIf($this->hasPeriodColumns(), 'performance_saved_graph.period_start already exists');

        $this->addSql(
            "ALTER TABLE `performance_saved_graph`
                ADD COLUMN `period_start` INT UNSIGNED DEFAULT NULL COMMENT 'Start of the range shown, when not a relative period'
                AFTER `time_period`,
                ADD COLUMN `period_end` INT UNSIGNED DEFAULT NULL COMMENT 'End of the range shown, when not a relative period'
                AFTER `period_start`"
        );
    }

    public function revert(Schema $schema): void
    {
        $this->skipIf(! $this->hasPeriodColumns(), 'performance_saved_graph.period_start does not exist');

        $this->addSql('ALTER TABLE `performance_saved_graph` DROP COLUMN `period_start`, DROP COLUMN `period_end`');
    }

    private function hasPeriodColumns(): bool
    {
        $count = $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'performance_saved_graph' AND COLUMN_NAME = 'period_start'"
        );

        return is_numeric($count) && (int) $count > 0;
    }
}
