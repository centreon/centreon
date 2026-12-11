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
 * Stores the graphs users save on the Performance graphs page. A graph belongs to one user and goes with them
 * (on delete cascade). The unique key on the owner and the name makes names unique per owner, case aside, under
 * concurrent saves too.
 *
 * Idempotent: the table is also part of createTables.sql for new platforms, with the same columns: a later change
 * to them needs a migration of its own.
 */
final class Version20261210200000 extends DdlMigration
{
    public function getDescription(): string
    {
        return 'Create the performance_saved_graph table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "CREATE TABLE IF NOT EXISTS `performance_saved_graph` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `contact_id` INT(11) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `metric_ids` TEXT NOT NULL COMMENT 'JSON list of metric ids, in drawing order',
                `time_period` VARCHAR(32) DEFAULT NULL,
                `period_start` INT UNSIGNED DEFAULT NULL COMMENT 'Start of the range shown, when not a relative period',
                `period_end` INT UNSIGNED DEFAULT NULL COMMENT 'End of the range shown, when not a relative period',
                `display` TEXT DEFAULT NULL COMMENT 'JSON: sampling and drawing of the chart and of its metrics',
                `created_at` INT UNSIGNED NOT NULL,
                `updated_at` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unique_performance_saved_graph_name` (`contact_id`, `name`),
                CONSTRAINT `fk_performance_saved_graph_contact_id`
                    FOREIGN KEY (`contact_id`) REFERENCES `contact` (`contact_id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function revert(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS `performance_saved_graph`');
    }
}
