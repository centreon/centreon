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

/**
 * Rewrites each geographic coordinates value of a table to its stored form, and clears the invalid ones.
 */
$normalizeGeoCoords = function (string $table, string $idColumn) use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = "Unable to normalize the geographic coordinates of the {$table} table";
    LoggerUpgrade::create()->info($version, "Normalizing the geographic coordinates of the {$table} table");

    /** @var array<int|string, string> $storedCoords */
    $storedCoords = $pearDB->fetchAllKeyValue(
        $pearDB->createQueryBuilder()
            ->select($idColumn, 'geo_coords')
            ->from($table)
            ->where($pearDB->createExpressionBuilder()->isNotNull('geo_coords'))
            ->getQuery()
    );

    $normalizedCount = 0;
    $clearedIds = [];
    $updateQuery = $pearDB->createQueryBuilder()
        ->update($table)
        ->set('geo_coords', ':geoCoords')
        ->where($pearDB->createExpressionBuilder()->equal($idColumn, ':id'))
        ->getQuery();
    foreach ($storedCoords as $id => $coords) {
        $normalizedCoords = CentreonUtils::normalizeStoredGeoCoords($coords);
        if ($normalizedCoords === $coords) {
            continue;
        }

        $pearDB->update(
            $updateQuery,
            QueryParameters::create([
                QueryParameter::string('geoCoords', $normalizedCoords),
                QueryParameter::int('id', (int) $id),
            ])
        );
        if ($normalizedCoords === null && trim($coords) !== '') {
            $clearedIds[] = $id;
        } else {
            $normalizedCount++;
        }
    }

    if ($normalizedCount === 0 && $clearedIds === []) {
        LoggerUpgrade::create()->info($version, "Geographic coordinates of the {$table} table already normalized");

        return;
    }

    if ($normalizedCount > 0) {
        LoggerUpgrade::create()->info(
            $version,
            sprintf('Normalized %d geographic coordinates of the %s table', $normalizedCount, $table)
        );
    }

    if ($clearedIds !== []) {
        LoggerUpgrade::create()->warning(
            $version,
            sprintf(
                'Cleared %d invalid geographic coordinates of the %s table (%s: [%s])',
                count($clearedIds),
                $table,
                $idColumn,
                implode(', ', $clearedIds)
            )
        );
    }
};

/**
 * Serves a menu entry with its React page: sets its URL, clears its URL options, flags it React, and forces
 * topology_show to '1', so an entry an earlier release hid shows again. It keeps its topology_page, so the menu access
 * rights granted on it still apply. Idempotent: it only sets the row to what it must be.
 */
$switchPageToReact = function (int $page, string $url, string $label) use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = "Unable to switch the {$label} menu to its React page";
    LoggerUpgrade::create()->info($version, "Switching the {$label} menu to its React page");

    $switchedCount = $pearDB->update(
        $pearDB->createQueryBuilder()
            ->update('topology')
            ->set('topology_url', ':url')
            ->set('topology_url_opt', 'NULL')
            ->set('is_react', ':isReact')
            ->set('topology_show', ':show')
            ->where($pearDB->createExpressionBuilder()->equal('topology_page', ':page'))
            ->getQuery(),
        QueryParameters::create([
            QueryParameter::string('url', $url),
            QueryParameter::string('isReact', '1'),
            QueryParameter::string('show', '1'),
            QueryParameter::int('page', $page),
        ])
    );

    if ($switchedCount > 0) {
        LoggerUpgrade::create()->info($version, "Switched the {$label} menu to its React page");

        return;
    }

    // Nothing changed: the menu is already switched, or its row is missing.
    $isMenuPresent = $pearDB->fetchOne(
        $pearDB->createQueryBuilder()
            ->select('1')
            ->from('topology')
            ->where($pearDB->createExpressionBuilder()->equal('topology_page', ':page'))
            ->getQuery(),
        QueryParameters::create([QueryParameter::int('page', $page)])
    ) !== false;

    if ($isMenuPresent) {
        LoggerUpgrade::create()->info($version, "The {$label} menu is already served by its React page");
    } else {
        LoggerUpgrade::create()->warning($version, "The {$label} menu is missing: it was not switched to its React page");
    }
};

/**
 * Offers the read-only access to a menu entry that had one access level only: its menu access form then offers No
 * access, Read/Write and Read Only instead of a single checkbox, which it stored as read-write. The existing grants
 * become read-only, so their holders keep what they had, viewing the page; an administrator grants read-write
 * explicitly. The grants are converted only in the run that switches the entry: a later run finds it switched and
 * leaves alone the read-write grants given since.
 */
$offerReadOnlyMenuAccess = function (int $page, string $label) use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = "Unable to offer the read-only access to the {$label} menu";
    LoggerUpgrade::create()->info($version, "Offering the read-only access to the {$label} menu");

    $menu = $pearDB->fetchAssociative(
        $pearDB->createQueryBuilder()
            ->select('topology_id', 'readonly')
            ->from('topology')
            ->where($pearDB->createExpressionBuilder()->equal('topology_page', ':page'))
            ->limit(1)
            ->getQuery(),
        QueryParameters::create([QueryParameter::int('page', $page)])
    );

    if ($menu === false) {
        LoggerUpgrade::create()->warning($version, "The {$label} menu is missing: no read-only access was offered");

        return;
    }

    // readonly '1' is the single checkbox; set to '0' below, in the same transaction as the conversion
    if ($menu['readonly'] !== '1') {
        LoggerUpgrade::create()->info($version, "The {$label} menu already offers the read-only access");

        return;
    }
    $topologyId = (int) $menu['topology_id'];

    // CentreonACL::ACL_ACCESS_READ_WRITE and ACL_ACCESS_READ_ONLY
    $convertedCount = $pearDB->update(
        $pearDB->createQueryBuilder()
            ->update('acl_topology_relations')
            ->set('access_right', ':readOnly')
            ->where($pearDB->createExpressionBuilder()->equal('topology_topology_id', ':topologyId'))
            ->andWhere($pearDB->createExpressionBuilder()->equal('access_right', ':readWrite'))
            ->getQuery(),
        QueryParameters::create([
            QueryParameter::int('readOnly', 2),
            QueryParameter::int('topologyId', $topologyId),
            QueryParameter::int('readWrite', 1),
        ])
    );

    $pearDB->update(
        $pearDB->createQueryBuilder()
            ->update('topology')
            ->set('readonly', ':readonly')
            ->where($pearDB->createExpressionBuilder()->equal('topology_id', ':topologyId'))
            ->getQuery(),
        QueryParameters::create([
            QueryParameter::string('readonly', '0'),
            QueryParameter::int('topologyId', $topologyId),
        ])
    );

    LoggerUpgrade::create()->info(
        $version,
        "Offered the read-only access to the {$label} menu: {$convertedCount} read-write grant(s) turned read-only"
    );
};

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
};

try {
    LoggerUpgrade::create()->info($version, "Starting upgrade script for version {$version}");

    // DDL statements for real time database
    // TODO add your function calls to update the real time database structure here

    // DDL statements for configuration database
    // TODO add your function calls to update the configuration database structure here
    $enlargeContactPagerAndAddressColumns();

    // Transactional queries for configuration database
    $errorMessage = 'Unable to start the configuration database transaction';
    if (! $pearDB->isTransactionActive()) {
        $pearDB->startTransaction();
    }

    // TODO add your function calls to update the configuration database data here
    $normalizeGeoCoords('host', 'host_id');
    $normalizeGeoCoords('service', 'service_id');
    $normalizeGeoCoords('hostgroup', 'hg_id');
    $normalizeGeoCoords('servicegroup', 'sg_id');
    $normalizeGeoCoords('meta_service', 'meta_id');
    $cleanHostSnmpVersions();
    $switchPageToReact(504, '/administration/sessions', 'Administration > Sessions');
    $offerReadOnlyMenuAccess(504, 'Administration > Sessions');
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
