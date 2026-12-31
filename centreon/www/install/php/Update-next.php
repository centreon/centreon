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

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\ConnectionInterface;
use Adaptation\Database\Connection\Exception\ConnectionException;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use Adaptation\Log\LoggerUpgrade;

require_once __DIR__ . '/../../../bootstrap.php';

$version = 'xx.xx.x';

$errorMessage = '';

/**
 * @var ConnectionInterface $pearDB
 * @var ConnectionInterface $pearDBO
 */

// TODO add your functions here

$cleanHostSnmpVersions = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to normalize the SNMP versions of hosts and host templates';
    LoggerUpgrade::create()->info($version, 'Normalizing the case and spaces of host and host template SNMP versions');

    // BINARY: the column collation ignores case and trailing spaces, which SnmpVersionEnum does not.
    // Configuration generation passes the value verbatim, so a '2C' host is SNMP v2c today and must stay so.
    $updatedRows = $pearDB->update(
        <<<'SQL'
            UPDATE `host`
            SET `host_snmp_version` = LOWER(TRIM(`host_snmp_version`))
            WHERE BINARY `host_snmp_version` NOT IN ('1', '2c', '3')
                AND LOWER(TRIM(`host_snmp_version`)) IN ('1', '2c', '3')
            SQL
    );

    LoggerUpgrade::create()->info($version, "Normalized the SNMP version of {$updatedRows} hosts and host templates");

    $errorMessage = 'Unable to reset the invalid SNMP versions of hosts and host templates';
    LoggerUpgrade::create()->info($version, 'Resetting the invalid SNMP versions of hosts and host templates to NULL');

    /** @var array<int|string, string> $invalidVersions */
    $invalidVersions = $pearDB->fetchAllKeyValue(
        <<<'SQL'
            SELECT `host_id`, `host_snmp_version`
            FROM `host`
            WHERE `host_snmp_version` IS NOT NULL
                AND BINARY `host_snmp_version` NOT IN ('1', '2c', '3')
            SQL
    );

    if ($invalidVersions === []) {
        LoggerUpgrade::create()->info($version, 'No invalid SNMP version on hosts and host templates');

        return;
    }

    $pearDB->update(
        <<<'SQL'
            UPDATE `host`
            SET `host_snmp_version` = NULL
            WHERE `host_snmp_version` IS NOT NULL
                AND BINARY `host_snmp_version` NOT IN ('1', '2c', '3')
            SQL
    );

    LoggerUpgrade::create()->warning(
        $version,
        sprintf(
            'Reset %d invalid SNMP versions of hosts and host templates to NULL (host_id => previous value: [%s])',
            count($invalidVersions),
            implode(', ', array_map(
                static fn (int|string $id, string $snmpVersion): string => sprintf("%d => '%s'", $id, $snmpVersion),
                array_keys($invalidVersions),
                $invalidVersions
            ))
        )
    );
};

$enlargeContactPagerAndAddressColumns = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to enlarge the pager and address columns of the contact table';
    LoggerUpgrade::create()->info($version, 'Enlarging the pager and address columns of the contact table to 1024');

    // Webhook URLs (e.g. Microsoft Teams) used as notification targets are longer than the previous sizes
    $alterQueries = [
        'contact_pager' => <<<'SQL'
            ALTER TABLE `contact` MODIFY COLUMN `contact_pager` VARCHAR(1024) DEFAULT NULL
            SQL,
        'contact_address1' => <<<'SQL'
            ALTER TABLE `contact` MODIFY COLUMN `contact_address1` VARCHAR(1024) DEFAULT NULL
            SQL,
        'contact_address2' => <<<'SQL'
            ALTER TABLE `contact` MODIFY COLUMN `contact_address2` VARCHAR(1024) DEFAULT NULL
            SQL,
        'contact_address3' => <<<'SQL'
            ALTER TABLE `contact` MODIFY COLUMN `contact_address3` VARCHAR(1024) DEFAULT NULL
            SQL,
        'contact_address4' => <<<'SQL'
            ALTER TABLE `contact` MODIFY COLUMN `contact_address4` VARCHAR(1024) DEFAULT NULL
            SQL,
        'contact_address5' => <<<'SQL'
            ALTER TABLE `contact` MODIFY COLUMN `contact_address5` VARCHAR(1024) DEFAULT NULL
            SQL,
        'contact_address6' => <<<'SQL'
            ALTER TABLE `contact` MODIFY COLUMN `contact_address6` VARCHAR(1024) DEFAULT NULL
            SQL,
    ];
    $columnsToEnlarge = [];
    foreach (array_keys($alterQueries) as $column) {
        $length = $pearDB->fetchOne(
            <<<'SQL'
                SELECT `CHARACTER_MAXIMUM_LENGTH`
                FROM `INFORMATION_SCHEMA`.`COLUMNS`
                WHERE `TABLE_SCHEMA` = :dbName
                    AND `TABLE_NAME` = 'contact'
                    AND `COLUMN_NAME` = :columnName
                SQL,
            QueryParameters::create([
                QueryParameter::string('dbName', $pearDB->getConnectionConfig()->getDatabaseNameConfiguration()),
                QueryParameter::string('columnName', $column),
            ])
        );
        if ($length === false) {
            throw new RuntimeException("Column {$column} not found in the contact table");
        }
        // Never shrink a column already enlarged
        if ((int) $length < 1024) {
            $columnsToEnlarge[] = $column;
        }
    }

    if ($columnsToEnlarge === []) {
        LoggerUpgrade::create()->info($version, 'Pager and address columns of the contact table already enlarged, skipping');

        return;
    }

    foreach ($columnsToEnlarge as $column) {
        $pearDB->executeStatement($alterQueries[$column]);
    }

    LoggerUpgrade::create()->info($version, 'Enlarged columns of the contact table: ' . implode(', ', $columnsToEnlarge));
};

$decodeContactPagerAndAddressHtmlEntities = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to decode the HTML entities of the contact pager and address values';
    LoggerUpgrade::create()->info($version, 'Decoding the HTML entities stored in the contact pager and address values');

    // The contact form used to store these values HTML-encoded, which broke the URLs passed to the notification commands.
    // A single pass, "&amp;" decoded last: a value entered as "&lt;" by the user, stored as "&amp;lt;", is restored as "&lt;".
    $updatedContacts = $pearDB->update(
        <<<'SQL'
            UPDATE `contact`
            SET
                `contact_pager` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
                    `contact_pager`, '&quot;', '"'), '&#039;', ''''), '&#34;', '"'), '&#39;', ''''), '&lt;', '<'), '&gt;', '>'),
                    '&amp;', '&'),
                `contact_address1` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
                    `contact_address1`, '&quot;', '"'), '&#039;', ''''), '&#34;', '"'), '&#39;', ''''), '&lt;', '<'), '&gt;', '>'),
                    '&amp;', '&'),
                `contact_address2` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
                    `contact_address2`, '&quot;', '"'), '&#039;', ''''), '&#34;', '"'), '&#39;', ''''), '&lt;', '<'), '&gt;', '>'),
                    '&amp;', '&'),
                `contact_address3` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
                    `contact_address3`, '&quot;', '"'), '&#039;', ''''), '&#34;', '"'), '&#39;', ''''), '&lt;', '<'), '&gt;', '>'),
                    '&amp;', '&'),
                `contact_address4` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
                    `contact_address4`, '&quot;', '"'), '&#039;', ''''), '&#34;', '"'), '&#39;', ''''), '&lt;', '<'), '&gt;', '>'),
                    '&amp;', '&'),
                `contact_address5` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
                    `contact_address5`, '&quot;', '"'), '&#039;', ''''), '&#34;', '"'), '&#39;', ''''), '&lt;', '<'), '&gt;', '>'),
                    '&amp;', '&'),
                `contact_address6` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
                    `contact_address6`, '&quot;', '"'), '&#039;', ''''), '&#34;', '"'), '&#39;', ''''), '&lt;', '<'), '&gt;', '>'),
                    '&amp;', '&')
            WHERE `contact_pager` REGEXP '&(quot|#039|#34|#39|lt|gt|amp);'
                OR `contact_address1` REGEXP '&(quot|#039|#34|#39|lt|gt|amp);'
                OR `contact_address2` REGEXP '&(quot|#039|#34|#39|lt|gt|amp);'
                OR `contact_address3` REGEXP '&(quot|#039|#34|#39|lt|gt|amp);'
                OR `contact_address4` REGEXP '&(quot|#039|#34|#39|lt|gt|amp);'
                OR `contact_address5` REGEXP '&(quot|#039|#34|#39|lt|gt|amp);'
                OR `contact_address6` REGEXP '&(quot|#039|#34|#39|lt|gt|amp);'
            SQL
    );

    LoggerUpgrade::create()->info($version, "HTML entities decoded for {$updatedContacts} contact(s)");

    // Not idempotent: recorded as executed so that the migration shipping the same decoding never runs again.
    $errorMessage = 'Unable to record the contact decoding as an executed migration';
    $pearDB->executeStatement(
        'INSERT IGNORE INTO `doctrine_migration_versions` (`version`, `executed_at`, `execution_time`) VALUES (:version, NOW(), 0)',
        QueryParameters::create([QueryParameter::string('version', 'Centreon\\Migrations\\Configuration\\Version20261218170003')])
    );
};

$createConfigurationMigrationTable = function () use ($pearDB, &$errorMessage): void {
    $errorMessage = 'Unable to create the doctrine_migration_versions table';
    $pearDB->executeStatement(
        <<<'SQL'
            CREATE TABLE IF NOT EXISTS `doctrine_migration_versions` (
                `version` VARCHAR(191) NOT NULL,
                `executed_at` DATETIME DEFAULT NULL,
                `execution_time` INT DEFAULT NULL,
                PRIMARY KEY (`version`)
            )
            SQL
    );
};

try {
    LoggerUpgrade::create()->info($version, "Starting upgrade script for version {$version}");

    // DDL statements for real time database
    // TODO add your function calls to update the real time database structure here

    // DDL statements for configuration database
    // TODO add your function calls to update the configuration database structure here
    $enlargeContactPagerAndAddressColumns();
    $createConfigurationMigrationTable();

    // Transactional queries for configuration database
    $errorMessage = 'Unable to start the configuration database transaction';
    if (! $pearDB->isTransactionActive()) {
        $pearDB->startTransaction();
    }

    // TODO add your function calls to update the configuration database data here
    $cleanHostSnmpVersions();
    $decodeContactPagerAndAddressHtmlEntities();

    $errorMessage = 'Unable to commit the configuration database transaction';
    $pearDB->commitTransaction();

    LoggerUpgrade::create()->info($version, "Upgrade script for version {$version} completed");

} catch (Throwable $throwable) {
    try {
        if ($pearDB->isTransactionActive()) {
            LoggerUpgrade::create()->info($version, "Rolling back transaction after error: {$errorMessage}");
            $pearDB->rollBackTransaction();
        }
    } catch (ConnectionException $rollbackException) {
        LoggerUpgrade::create()->stepFailure(
            $version,
            'php_script_rollback',
            "UPGRADE - {$version}: error while rolling back the upgrade operation for : {$errorMessage}",
            $rollbackException
        );

        throw new RuntimeException(
            message: "UPGRADE - {$version}: " . $errorMessage,
            previous: $throwable
        );
    }

    throw new RuntimeException(
        message: "UPGRADE - {$version}: " . $errorMessage,
        previous: $throwable
    );
}
