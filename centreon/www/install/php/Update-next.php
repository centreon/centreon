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
 * Moves the Images menu out of Administration > Parameters to its own Administration entry, served by its React page.
 * The row keeps its topology_id, so the menu access rights granted on it still apply.
 */
$moveImagesMenu = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to move the Images menu to Administration > Images';
    LoggerUpgrade::create()->info($version, 'Moving the Images menu to Administration > Images');

    $findUrlOfPage = $pearDB->createQueryBuilder()
        ->select('topology_url')
        ->from('topology')
        ->where($pearDB->createExpressionBuilder()->equal('topology_page', ':page'))
        ->getQuery();
    $urlOfTargetPage = $pearDB->fetchOne($findUrlOfPage, QueryParameters::create([QueryParameter::int('page', 511)]));
    $formerPageExists = $pearDB->fetchOne($findUrlOfPage, QueryParameters::create([QueryParameter::int('page', 50102)])) !== false;

    // Two rows sharing a page would break the menu and its access rights: stop rather than guess.
    if ($urlOfTargetPage !== false && $urlOfTargetPage !== '/administration/images') {
        throw new RuntimeException('The menu page 511 is already used by another menu: the Images menu cannot be moved');
    }

    if ($urlOfTargetPage !== false && $formerPageExists) {
        throw new RuntimeException(
            'Both the former Images menu (page 50102) and Administration > Images (page 511) exist: delete one of them, then upgrade again'
        );
    }

    if ($urlOfTargetPage !== false) {
        LoggerUpgrade::create()->info($version, 'The Images menu is already in Administration > Images');

        return;
    }

    if (! $formerPageExists) {
        // a remote server hides the menu, as disablemenus.sql does
        $isRemote = $pearDB->fetchOne(
            $pearDB->createQueryBuilder()
                ->select('value')
                ->from('informations')
                ->where($pearDB->createExpressionBuilder()->equal('`key`', ':key'))
                ->getQuery(),
            QueryParameters::create([QueryParameter::string('key', 'isRemote')])
        ) === 'yes';
        $pearDB->insert(
            $pearDB->createQueryBuilder()
                ->insert('topology')
                ->values([
                    'topology_name' => ':name',
                    'topology_parent' => ':parent',
                    'topology_page' => ':page',
                    'topology_order' => ':order',
                    'topology_group' => ':group',
                    'topology_url' => ':url',
                    'topology_show' => ':show',
                    'readonly' => ':readonly',
                    'is_react' => ':isReact',
                ])
                ->getQuery(),
            QueryParameters::create([
                QueryParameter::string('name', 'Images'),
                QueryParameter::int('parent', 5),
                QueryParameter::int('page', 511),
                QueryParameter::int('order', 10),
                QueryParameter::int('group', 1),
                QueryParameter::string('url', '/administration/images'),
                QueryParameter::string('show', $isRemote ? '0' : '1'),
                QueryParameter::string('readonly', '1'),
                QueryParameter::string('isReact', '1'),
            ])
        );
        LoggerUpgrade::create()->warning(
            $version,
            $isRemote
                ? 'The Images menu (page 50102) is missing: Administration > Images (page 511) was created hidden, as on any remote server'
                : 'The Images menu (page 50102) is missing: Administration > Images (page 511) was created, grant it in the menu access rules'
        );

        return;
    }

    $pearDB->update(
        $pearDB->createQueryBuilder()
            ->update('topology')
            ->set('topology_parent', ':parent')
            ->set('topology_page', ':newPage')
            ->set('topology_group', ':group')
            ->set('topology_order', ':order')
            ->set('topology_url', ':url')
            ->set('topology_url_opt', 'NULL')
            ->set('is_react', ':isReact')
            ->where($pearDB->createExpressionBuilder()->equal('topology_page', ':oldPage'))
            ->getQuery(),
        QueryParameters::create([
            QueryParameter::int('parent', 5),
            QueryParameter::int('newPage', 511),
            QueryParameter::int('group', 1),
            QueryParameter::int('order', 10),
            QueryParameter::string('url', '/administration/images'),
            QueryParameter::string('isReact', '1'),
            QueryParameter::int('oldPage', 50102),
        ])
    );
    LoggerUpgrade::create()->info($version, 'Moved the Images menu to Administration > Images (page 511)');
};

/**
 * Warns about the legacy image folders whose directory no folder may have now: Administration > Images and the
 * synchronization leave them out. Changes nothing.
 */
$reportUnsupportedImageFolders = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to look for the image folders of unsupported names';
    LoggerUpgrade::create()->info($version, 'Looking for the image folders of unsupported names');

    $directory = "COALESCE(NULLIF(dir_alias, ''), dir_name)";

    try {
        /** @var list<int|string> $folderIds */
        $folderIds = $pearDB->fetchFirstColumn(
            $pearDB->createQueryBuilder()
                ->select('dir_id')
                ->from('view_img_dir')
                // the SQL counterpart of MediaDirectory::PATTERN
                ->where("{$directory} IS NULL OR {$directory} NOT REGEXP :pattern")
                ->orderBy('dir_id')
                ->getQuery(),
            QueryParameters::create([QueryParameter::string('pattern', '^[a-zA-Z0-9_-]+\\z')])
        );
    } catch (ConnectionException $exception) {
        // a check that changes nothing never stops the upgrade
        LoggerUpgrade::create()->warning($version, 'Unable to look for the image folders of unsupported names: skipped', $exception);

        return;
    }

    if ($folderIds === []) {
        LoggerUpgrade::create()->info($version, 'Every image folder has a supported name');

        return;
    }

    LoggerUpgrade::create()->warning(
        $version,
        sprintf(
            '%d image folders are hidden from Administration > Images and the synchronization: their directory name '
            . 'holds other characters than letters, digits, "_" and "-"; rename them on disk and in the database '
            . 'to show them (dir_id: [%s])',
            count($folderIds),
            implode(', ', $folderIds)
        )
    );
};

/**
 * Shifts the Administration entries that came after Extensions, so that Images shows right below it. An order an
 * administrator changed is left alone.
 */
$makeRoomForImagesMenu = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to reorder the Administration menu around Images';
    LoggerUpgrade::create()->info($version, 'Reordering the Administration menu around Images');

    $shiftQuery = $pearDB->createQueryBuilder()
        ->update('topology')
        ->set('topology_order', ':newOrder')
        ->where(
            $pearDB->createExpressionBuilder()->equal('topology_page', ':page'),
            $pearDB->createExpressionBuilder()->equal('topology_order', ':oldOrder'),
        )
        ->getQuery();
    $findOrderQuery = $pearDB->createQueryBuilder()
        ->select('topology_order')
        ->from('topology')
        ->where($pearDB->createExpressionBuilder()->equal('topology_page', ':page'))
        ->getQuery();

    foreach ([[509, 'Authentication', 10, 11], [508, 'Logs', 11, 12]] as [$page, $label, $oldOrder, $newOrder]) {
        $shiftedCount = $pearDB->update(
            $shiftQuery,
            QueryParameters::create([
                QueryParameter::int('newOrder', $newOrder),
                QueryParameter::int('page', $page),
                QueryParameter::int('oldOrder', $oldOrder),
            ])
        );
        if ($shiftedCount > 0) {
            LoggerUpgrade::create()->info($version, "Moved the {$label} menu (page {$page}) to order {$newOrder}");

            continue;
        }

        $currentOrder = $pearDB->fetchOne($findOrderQuery, QueryParameters::create([QueryParameter::int('page', $page)]));
        if ($currentOrder === false) {
            LoggerUpgrade::create()->warning($version, "The {$label} menu (page {$page}) is missing: it was not reordered");
        } elseif ((int) $currentOrder === $newOrder) {
            LoggerUpgrade::create()->info($version, "The {$label} menu (page {$page}) is already at order {$newOrder}");
        } else {
            LoggerUpgrade::create()->info(
                $version,
                sprintf('The %s menu (page %d) keeps its custom order %d', $label, $page, (int) $currentOrder)
            );
        }
    }
};

/**
 * Deletes the Media group header of Administration > Parameters, left empty once Images moved out of it.
 */
$removeEmptyMediaMenuGroup = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to remove the empty Media group of Administration > Parameters';
    LoggerUpgrade::create()->info($version, 'Removing the empty Media group of Administration > Parameters');

    $parameters = QueryParameters::create([QueryParameter::int('parent', 501), QueryParameter::int('group', 11)]);

    // A module may still have put a page in that group: the header then stays.
    $pagesLeftInGroup = $pearDB->fetchOne(
        $pearDB->createQueryBuilder()
            ->select('COUNT(*)')
            ->from('topology')
            ->where(
                $pearDB->createExpressionBuilder()->equal('topology_parent', ':parent'),
                $pearDB->createExpressionBuilder()->equal('topology_group', ':group'),
                $pearDB->createExpressionBuilder()->isNotNull('topology_page'),
            )
            ->getQuery(),
        $parameters
    );
    if ((int) $pagesLeftInGroup > 0) {
        LoggerUpgrade::create()->info(
            $version,
            sprintf('The Media group of Administration > Parameters still holds %d menus: it is kept', (int) $pagesLeftInGroup)
        );

        return;
    }

    $deletedCount = $pearDB->delete(
        $pearDB->createQueryBuilder()
            ->delete('topology')
            ->where(
                $pearDB->createExpressionBuilder()->equal('topology_parent', ':parent'),
                $pearDB->createExpressionBuilder()->equal('topology_group', ':group'),
                $pearDB->createExpressionBuilder()->isNull('topology_page'),
            )
            ->getQuery(),
        $parameters
    );

    LoggerUpgrade::create()->info(
        $version,
        $deletedCount > 0
            ? 'Removed the empty Media group of Administration > Parameters'
            : 'The Media group of Administration > Parameters is already removed'
    );
};

/**
 * Points the users whose default page was the former Images page to its new page.
 */
$redirectImagesDefaultPage = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to update the users whose default page is the Images menu';
    LoggerUpgrade::create()->info($version, 'Updating the users whose default page is the Images menu');

    $updatedCount = $pearDB->update(
        $pearDB->createQueryBuilder()
            ->update('contact')
            ->set('default_page', ':newPage')
            ->where($pearDB->createExpressionBuilder()->equal('default_page', ':oldPage'))
            ->getQuery(),
        QueryParameters::create([QueryParameter::int('newPage', 511), QueryParameter::int('oldPage', 50102)])
    );

    LoggerUpgrade::create()->info(
        $version,
        $updatedCount > 0
            ? sprintf('Updated the default page of %d users to the Images menu', $updatedCount)
            : 'No user has the former Images menu as default page'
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
    $moveImagesMenu();
    $reportUnsupportedImageFolders();
    $makeRoomForImagesMenu();
    $removeEmptyMediaMenuGroup();
    $redirectImagesDefaultPage();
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
