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

use App\Upgrade\Infrastructure\Migration\DmlMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261218170002 extends DmlMigration
{
    public function getDescription(): string
    {
        return 'Normalize the case and spaces of the host SNMP versions, and reset the invalid ones';
    }

    public function up(Schema $schema): void
    {
        // BINARY: the column collation ignores case and trailing spaces, which SnmpVersionEnum does not.
        $this->addSql(<<<'SQL'
            UPDATE `host`
            SET `host_snmp_version` = LOWER(TRIM(`host_snmp_version`))
            WHERE BINARY `host_snmp_version` NOT IN ('1', '2c', '3')
                AND LOWER(TRIM(`host_snmp_version`)) IN ('1', '2c', '3')
            SQL);

        // Read before the statements run: the values the first one normalizes are left out.
        /** @var array<int|string, string> $invalid */
        $invalid = $this->connection->fetchAllKeyValue(<<<'SQL'
            SELECT `host_id`, `host_snmp_version`
            FROM `host`
            WHERE `host_snmp_version` IS NOT NULL
                AND BINARY LOWER(TRIM(`host_snmp_version`)) NOT IN ('1', '2c', '3')
            ORDER BY `host_id`
            SQL);
        if ($invalid === []) {
            return;
        }

        $this->addSql(<<<'SQL'
            UPDATE `host`
            SET `host_snmp_version` = NULL
            WHERE `host_snmp_version` IS NOT NULL
                AND BINARY LOWER(TRIM(`host_snmp_version`)) NOT IN ('1', '2c', '3')
            SQL);
        $this->warnIf(true, sprintf(
            'Reset %d invalid SNMP versions of hosts and host templates to NULL (host_id => previous value: [%s])',
            count($invalid),
            implode(', ', array_map(
                static fn (int|string $id, string $version): string => sprintf("%d => '%s'", $id, $version),
                array_keys($invalid),
                $invalid,
            )),
        ));
    }

    public function revert(Schema $schema): void
    {
        $this->write('The normalized SNMP versions stay: their previous values are not kept');
    }
}
