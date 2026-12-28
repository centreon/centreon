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

namespace RealtimeFailure\Migrations;

use App\Upgrade\Infrastructure\Migration\DmlMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20260101000002 extends DmlMigration
{
    public function getDescription(): string
    {
        return 'Fixture realtime-failure Version20260101000002';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('INSERT INTO ' . $this->realtimeTable('fx_module_realtime_failure') . ' (id) VALUES (1)');
        // Duplicate key: the row above must be rolled back with it.
        $this->addSql('INSERT INTO ' . $this->realtimeTable('fx_module_realtime_failure') . ' (id) VALUES (1)');
    }

    public function revert(Schema $schema): void
    {
        $this->addSql('DELETE FROM ' . $this->realtimeTable('fx_module_realtime_failure'));
    }
}
