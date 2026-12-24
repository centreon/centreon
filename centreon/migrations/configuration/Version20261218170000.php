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

final class Version20261218170000 extends DdlMigration
{
    private const array COLUMNS = ['contact_pager', 'contact_address1', 'contact_address2', 'contact_address3', 'contact_address4', 'contact_address5', 'contact_address6'];
    private const int LENGTH = 1024;

    public function getDescription(): string
    {
        return 'Enlarge the pager and address columns of contacts to 1024 characters, for long webhook URLs';
    }

    public function up(Schema $schema): void
    {
        $table = $this->connection->createSchemaManager()->introspectTableByUnquotedName('contact');
        // Never shrink a column already enlarged.
        $columns = array_values(array_filter(
            self::COLUMNS,
            static fn (string $column): bool => ($table->getColumn($column)->getLength() ?? PHP_INT_MAX) < self::LENGTH,
        ));
        if ($columns === []) {
            $this->write('The pager and address columns of contacts are already enlarged');

            return;
        }

        $this->addSql('ALTER TABLE `contact` ' . implode(', ', array_map(
            static fn (string $column): string => sprintf('MODIFY COLUMN `%s` VARCHAR(%d) DEFAULT NULL', $column, self::LENGTH),
            $columns,
        )));
    }

    public function revert(Schema $schema): void
    {
        // Shrinking them back would truncate the values entered since.
        $this->write('The pager and address columns of contacts stay enlarged');
    }
}
