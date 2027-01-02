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
 * Serves a menu entry with its React page: sets its URL, clears its URL options and flags it React. It keeps its
 * topology_page, so the menu access rights granted on it still apply. Idempotent: it only sets the row to what it must be.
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
            ->where($pearDB->createExpressionBuilder()->equal('topology_page', ':page'))
            ->getQuery(),
        QueryParameters::create([
            QueryParameter::string('url', $url),
            QueryParameter::string('isReact', '1'),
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
        LoggerUpgrade::create()->warning(
            $version,
            "The {$label} menu entry is missing: the {$label} page will not be reachable"
        );
    }
};

/**
 * Adds the menu entry of the Poller Performance page, as a fresh install does. Idempotent.
 */
$addPollerPerformanceMenu = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to add the Poller Performance menu';
    $isMenuPresent = $pearDB->fetchOne(
        $pearDB->createQueryBuilder()
            ->select('1')
            ->from('topology')
            ->where($pearDB->createExpressionBuilder()->equal('topology_page', ':page'))
            ->getQuery(),
        QueryParameters::create([QueryParameter::int('page', 50504)])
    ) !== false;
    if ($isMenuPresent) {
        LoggerUpgrade::create()->info($version, 'The Poller Performance menu already exists');

        return;
    }

    $pearDB->insert(
        <<<'SQL'
            INSERT INTO topology
                (topology_name, topology_parent, topology_page, topology_order, topology_group, topology_url, topology_show, readonly, is_react)
            VALUES
                ('Poller Performance', 505, 50504, 10, 1, '/administration/platform-status/poller-performance', '1', '1', '1')
            SQL
    );
    LoggerUpgrade::create()->info($version, 'Added the Poller Performance menu');
};

/**
 * Hides a menu entry whose page now opens from another one. The row stays: it carries the access rights to the page.
 * Idempotent.
 */
$hideMenu = function (int $page, string $label) use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = "Unable to hide the {$label} menu";
    LoggerUpgrade::create()->info($version, "Hiding the {$label} menu");

    $pearDB->update(
        $pearDB->createQueryBuilder()
            ->update('topology')
            ->set('topology_show', ':show')
            ->where($pearDB->createExpressionBuilder()->equal('topology_page', ':page'))
            ->getQuery(),
        QueryParameters::create([QueryParameter::string('show', '0'), QueryParameter::int('page', $page)])
    );
};

/**
 * Grants the Poller Performance page to the menu accesses that give both the Broker and the Engine Statistics: it leads
 * to these pages, now hidden, and shows the same pollers. Idempotent.
 */
$grantPollerPerformance = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to grant the Poller Performance menu';

    $grantedCount = $pearDB->insert(
        <<<'SQL'
            INSERT INTO acl_topology_relations (topology_topology_id, acl_topo_id, access_right)
            SELECT performance.topology_id, granted.acl_topo_id, 1
            FROM topology performance
            INNER JOIN (
                SELECT relation.acl_topo_id
                FROM acl_topology_relations relation
                INNER JOIN topology ON topology.topology_id = relation.topology_topology_id
                WHERE topology.topology_page IN (50501, 50502) AND relation.access_right IN (1, 2)
                GROUP BY relation.acl_topo_id
                HAVING COUNT(DISTINCT topology.topology_page) = 2
            ) granted
            WHERE performance.topology_page = 50504
                AND NOT EXISTS (
                    SELECT 1
                    FROM acl_topology_relations existing
                    WHERE existing.topology_topology_id = performance.topology_id
                        AND existing.acl_topo_id = granted.acl_topo_id
                )
            SQL
    );
    LoggerUpgrade::create()->info($version, "Granted the Poller Performance menu to {$grantedCount} menu access(es)");

    /** @var list<string> $names */
    $names = $pearDB->fetchFirstColumn(
        <<<'SQL'
            SELECT access.acl_topo_name
            FROM acl_topology access
            INNER JOIN acl_topology_relations relation ON relation.acl_topo_id = access.acl_topo_id
            INNER JOIN topology ON topology.topology_id = relation.topology_topology_id
            WHERE topology.topology_page IN (50501, 50502) AND relation.access_right IN (1, 2)
            GROUP BY access.acl_topo_id, access.acl_topo_name
            HAVING COUNT(DISTINCT topology.topology_page) = 1
            SQL
    );
    if ($names !== []) {
        LoggerUpgrade::create()->warning(
            $version,
            sprintf(
                'These menu accesses give the Broker or the Engine Statistics only, which left the menu: grant them Poller Performance to keep an entry (%s)',
                implode(', ', $names)
            )
        );
    }
};

/**
 * Leaves a menu entry without a page of its own: it then opens the first page below it.
 */
$clearMenuUrl = function (int $page, string $label) use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = "Unable to clear the URL of the {$label} menu";
    LoggerUpgrade::create()->info($version, "Clearing the URL of the {$label} menu");

    $pearDB->update(
        $pearDB->createQueryBuilder()
            ->update('topology')
            ->set('topology_url', 'NULL')
            ->set('topology_url_opt', 'NULL')
            ->where($pearDB->createExpressionBuilder()->equal('topology_page', ':page'))
            ->getQuery(),
        QueryParameters::create([QueryParameter::int('page', $page)])
    );
};

/**
 * Opens Poller Performance for the contacts that opened on Platform Status or on one of the pages now hidden, when they
 * have access to it, by themselves or through their templates. The others keep the hidden page, which still opens.
 * Platform Status has no URL anymore, and a contact left on it could not log in: it has no default page left. A template
 * moves off Platform Status whatever its access, as its contacts inherit the page.
 */
$moveDefaultPages = function () use ($pearDB, &$errorMessage, $version): void {
    $errorMessage = 'Unable to move the default page of the contacts that open on Platform Status';
    LoggerUpgrade::create()->info($version, 'Moving the default page of the contacts that open on Platform Status');

    /** @var list<int|string> $grantedIds */
    $grantedIds = $pearDB->fetchFirstColumn(
        <<<'SQL'
            SELECT DISTINCT member.contact_id
            FROM (
                SELECT contact_contact_id AS contact_id, acl_group_id
                FROM acl_group_contacts_relations
                UNION
                SELECT contactgroup_contact_relation.contact_contact_id, acl_group_contactgroups_relations.acl_group_id
                FROM acl_group_contactgroups_relations
                INNER JOIN contactgroup_contact_relation
                    ON contactgroup_contact_relation.contactgroup_cg_id = acl_group_contactgroups_relations.cg_cg_id
            ) member
            INNER JOIN acl_groups ON acl_groups.acl_group_id = member.acl_group_id AND acl_groups.acl_group_activate = '1'
            INNER JOIN acl_group_topology_relations granted ON granted.acl_group_id = member.acl_group_id
            INNER JOIN acl_topology ON acl_topology.acl_topo_id = granted.acl_topology_id AND acl_topology.acl_topo_activate = '1'
            INNER JOIN acl_topology_relations relation ON relation.acl_topo_id = acl_topology.acl_topo_id AND relation.access_right IN (1, 2)
            INNER JOIN topology ON topology.topology_id = relation.topology_topology_id AND topology.topology_page = 50504
            SQL
    );
    $isGranted = array_fill_keys(array_map(intval(...), $grantedIds), true);
    /** @var array<int, int|string|null> $templateIds */
    $templateIds = $pearDB->fetchAllKeyValue('SELECT contact_id, contact_template_id FROM contact');
    /** @var list<array{contact_id: int|string, is_moved: int|string}> $contacts */
    $contacts = $pearDB->fetchAllAssociative(
        <<<'SQL'
            SELECT contact_id, (contact_admin = '1' OR (contact_register = 0 AND default_page = 505)) AS is_moved
            FROM contact
            WHERE default_page IN (505, 50501, 50502)
            SQL
    );

    foreach ($contacts as $contact) {
        $contactId = (int) $contact['contact_id'];
        $isMoved = (bool) $contact['is_moved'];
        $id = $contactId;
        // a template may lead back to itself
        $seenIds = [];
        while (! $isMoved && $id !== 0 && ! isset($seenIds[$id])) {
            $seenIds[$id] = true;
            $isMoved = isset($isGranted[$id]);
            $id = (int) ($templateIds[$id] ?? 0);
        }
        if ($isMoved) {
            $pearDB->update(
                'UPDATE contact SET default_page = 50504 WHERE contact_id = :id',
                QueryParameters::create([QueryParameter::int('id', $contactId)])
            );
        }
    }
    $pearDB->update('UPDATE contact SET default_page = NULL WHERE default_page = 505');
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
    $switchPageToReact(50501, '/administration/platform-status/broker-statistics', 'Administration > Platform Status > Broker Statistics');
    $switchPageToReact(50502, '/administration/platform-status/engine-statistics', 'Administration > Platform Status > Engine Statistics');
    $switchPageToReact(50503, '/administration/platform-status/databases', 'Administration > Platform Status > Databases');
    $addPollerPerformanceMenu();
    $grantPollerPerformance();
    $hideMenu(50501, 'Administration > Platform Status > Broker Statistics');
    $hideMenu(50502, 'Administration > Platform Status > Engine Statistics');
    $clearMenuUrl(505, 'Administration > Platform Status');
    $moveDefaultPages();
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
