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

if (! defined('CENTREON_DEPLOYMENT_DIR')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../../../bootstrap.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../../functions.php';

$return = [
    'id' => 'configfile',
    'result' => 1,
    'msg' => '',
];

$step = new CentreonLegacy\Core\Install\Step\Step6($dependencyInjector);
$parameters = $step->getDatabaseConfiguration();
$configuration = $step->getBaseConfiguration();
$engine = $step->getEngineConfiguration();
$gorgonePassword = generatePassword();
$filesystem = $dependencyInjector['filesystem'];

// New credential files must be private from their first write.
$previousMask = umask(0137);
$host = $parameters['address'] ?: 'localhost';

/*
 * User-provided values are written into single-quoted PHP/Perl literals and
 * double-quoted YAML literals: escape them for their literal context.
 */

// Escape a value for a single-quoted PHP or Perl string literal.
$escapeSingleQuoted = static fn (string $value): string => str_replace(
    ['\\', "'"],
    ['\\\\', "\\'"],
    $value
);

// Escape a value for a double-quoted YAML string literal.
$escapeDoubleQuoted = static fn (string $value): string => str_replace(
    ['\\', '"'],
    ['\\\\', '\"'],
    $value
);

// Macros whose values are user-provided (directly or indirectly).
$userMacros = [
    '--ADDRESS--' => $host,
    '--DBUSER--' => $parameters['db_user'],
    '--DBPASS--' => $parameters['db_password'],
    '--CONFDB--' => $parameters['db_configuration'],
    '--STORAGEDB--' => $parameters['db_storage'],
    '--DBPORT--' => $parameters['port'],
    '--ENGINE_COMMAND--' => $engine['monitoring_var_lib'] . '/rw/centengine.cmd',
];

// Macros with trusted, server-side values (paths, constants).
$trustedMacros = [
    '--CENTREONDIR--' => $configuration['centreon_dir'],
    '--CENTREON_CACHEDIR--' => $configuration['centreon_cachedir'],
    '--INSTANCEMODE--' => 'central',
    '--CENTREON_VARLIB--' => $configuration['centreon_varlib'],
    // specific additional mandatory parameters used by Gorgone.d in a full ZMQ mode
    '--CENTREON_SPOOL--' => '/var/spool/centreon',
    '--HTTPSERVERADDRESS--' => '0.0.0.0',
    '--HTTPSERVERPORT--' => '8085',
    '--SSLMODE--' => 'false',
    '--CENTREON_TRAPDIR--' => '/etc/snmp/centreon_traps',
    '--GORGONE_VARLIB--' => '/var/lib/centreon-gorgone',
    '@GORGONE_USER@' => 'centreon-gorgone',
    '@GORGONE_PASSWORD@' => $gorgonePassword,
];

// Replacement set for single-quoted literal files (centreon.conf.php, conf.pm).
$singleQuotedReplacements = array_merge(
    array_map($escapeSingleQuoted, $userMacros),
    $trustedMacros
);

// Replacement set for double-quoted literal files (YAML).
$doubleQuotedReplacements = array_merge(
    array_map($escapeDoubleQuoted, $userMacros),
    $trustedMacros
);

$centreonEtcPath = rtrim($configuration['centreon_etc'], '/');

/**
 * centreon.conf.php
 */
$centreonConfFile = $centreonEtcPath . '/centreon.conf.php';
$contents = $filesystem->readFile('../../var/configFileTemplate');
$contents = strtr($contents, $singleQuotedReplacements);
$filesystem->dumpFile($centreonConfFile, $contents);
$filesystem->chmod($centreonConfFile, 0640);

/**
 * conf.pm
 */
$centreonConfPmFile = $centreonEtcPath . '/conf.pm';
$contents = $filesystem->readFile('../../var/configFilePmTemplate');
$contents = strtr($contents, $singleQuotedReplacements);
$filesystem->dumpFile($centreonConfPmFile, $contents);
$filesystem->chmod($centreonConfPmFile, 0640);

/**
 * Database configuration file
 */
$gorgoneDatabaseFile = $centreonEtcPath . '/config.d/10-database.yaml';
$contents = $filesystem->readFile('../../var/databaseTemplate.yaml');
$contents = strtr($contents, $doubleQuotedReplacements);
$filesystem->dumpFile($gorgoneDatabaseFile, $contents);

/**
 * Gorgone API configuration file
 */
$apiConfigurationFile = $centreonEtcPath . '/../centreon-gorgone/config.d/31-centreon-api.yaml';
if (file_exists($apiConfigurationFile) && is_writable($apiConfigurationFile)) {
    $filesystem->dumpFile(
        $apiConfigurationFile,
        strtr($filesystem->readFile($apiConfigurationFile), $doubleQuotedReplacements),
    );
}

/**
 * Gorgone daemon configuration file for a central
 */
$gorgoneCoreFileForCentral = $centreonEtcPath . '/../centreon-gorgone/config.d/40-gorgoned.yaml';
if (is_writable(dirname($gorgoneCoreFileForCentral))) {
    $contents = $filesystem->readFile('../../var/gorgone/gorgoneCentralTemplate.yaml');
    $contents = strtr($contents, $doubleQuotedReplacements);
    $filesystem->dumpFile($gorgoneCoreFileForCentral, $contents);
}

umask($previousMask);
$return['result'] = 0;
return $return;
