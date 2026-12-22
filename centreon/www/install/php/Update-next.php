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
 * Serves a menu entry with its React page, shown in the menu or not. It keeps its topology_page, so the menu access
 * rights granted on it still apply. Idempotent: it only sets the row to what it must be.
 */
$switchPageToReact = function (int $page, string $url, string $label, bool $isShown = true) use ($pearDB, &$errorMessage, $version): void {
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
            QueryParameter::string('show', $isShown ? '1' : '0'),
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
 * Stops loading the scripts of legacy pages served by React: the timeline of Reporting > Availability. Idempotent.
 *
 * @param list<int> $pages
 */
$removeLegacyPageScripts = function (array $pages, string $label) use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = "Unable to remove the legacy scripts of the {$label} menu";

    $removedCount = $pearDB->delete(
        $pearDB->createQueryBuilder()
            ->delete('topology_JS')
            ->where($pearDB->createExpressionBuilder()->in('id_page', array_map(
                static fn (int $index): string => ":page{$index}",
                array_keys($pages),
            )))
            ->getQuery(),
        QueryParameters::create(array_map(
            static fn (int $page, int $index): QueryParameter => QueryParameter::int("page{$index}", $page),
            $pages,
            array_keys($pages),
        ))
    );

    LoggerUpgrade::create()->info($version, "Removed {$removedCount} legacy script(s) of the {$label} menu");
};

/**
 * Opens a menu entry for the users whose default page is one it replaces: the menu no longer shows those, so the user
 * forms, that only offer the pages shown, would drop the choice. Idempotent.
 *
 * @param non-empty-list<int> $replacedPages
 */
$moveDefaultPages = function (array $replacedPages, int $page, string $label) use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = "Unable to move the default pages of users to the {$label} menu";

    $movedCount = $pearDB->update(
        $pearDB->createQueryBuilder()
            ->update('contact')
            ->set('default_page', ':page')
            ->where($pearDB->createExpressionBuilder()->in('default_page', array_map(
                static fn (int $index): string => ":replaced{$index}",
                array_keys($replacedPages),
            )))
            ->getQuery(),
        QueryParameters::create([
            QueryParameter::int('page', $page),
            ...array_map(
                static fn (int $replaced, int $index): QueryParameter => QueryParameter::int("replaced{$index}", $replaced),
                $replacedPages,
                array_keys($replacedPages),
            ),
        ])
    );

    LoggerUpgrade::create()->info($version, "Moved the default page of {$movedCount} user(s) to the {$label} menu");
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
    // a single entry, whose page picks the type of report: the others keep the access rights to each type
    $switchPageToReact(307, '/reporting/availability', 'Reporting > Availability');
    $switchPageToReact(30701, '/reporting/availability/hosts', 'Reporting > Availability > Hosts', false);
    $switchPageToReact(30702, '/reporting/availability/services', 'Reporting > Availability > Services', false);
    $switchPageToReact(30703, '/reporting/availability/host-groups', 'Reporting > Availability > Host Groups', false);
    $switchPageToReact(30704, '/reporting/availability/service-groups', 'Reporting > Availability > Service Groups', false);
    $moveDefaultPages([30701, 30703, 30704], 307, 'Reporting > Availability');
    $removeLegacyPageScripts([307, 30701, 30702, 30703, 30704], 'Reporting > Availability');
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
