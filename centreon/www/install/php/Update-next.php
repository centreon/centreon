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

try {
    LoggerUpgrade::create()->info($version, "Starting upgrade script for version {$version}");

    // DDL statements for real time database
    // TODO add your function calls to update the real time database structure here

    // DDL statements for configuration database
    // TODO add your function calls to update the configuration database structure here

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
