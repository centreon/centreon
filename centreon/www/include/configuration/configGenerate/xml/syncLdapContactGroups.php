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

// Refreshes the members of the LDAP contact groups from the LDAP servers, once for a whole export: the generation of
// each poller is then called with ldap_sync=false, so that exports running at the same time do not refresh them together.

ini_set('display_errors', 'Off');

require_once realpath(__DIR__ . '/../../../../../config/centreon.config.php');
require_once realpath(__DIR__ . '/../../../../../config/bootstrap.php');
require_once realpath(__DIR__ . '/../../../../../bootstrap.php');
require_once _CENTREON_PATH_ . 'www/include/configuration/configGenerate/exportAccess-Func.php';
require_once _CENTREON_PATH_ . 'www/class/centreon.class.php';
require_once _CENTREON_PATH_ . 'www/class/centreonContactgroup.class.php';
require_once _CENTREON_PATH_ . 'www/class/centreonACL.class.php';
require_once _CENTREON_PATH_ . 'www/class/centreonDB.class.php';
require_once _CENTREON_PATH_ . 'www/class/centreonXML.class.php';
require_once _CENTREON_PATH_ . 'www/class/centreonSession.class.php';

global $dependencyInjector;

$pearDB = $dependencyInjector['configuration_db'];
$xml = new CentreonXML();

checkExportAuthentication($xml, $pearDB);
checkExportPermission($xml, getExportUser());

$xml->startElement('response');
try {
    $enabledLdapCount = (int) $pearDB->fetchOne(
        <<<'SQL'
            SELECT COUNT(*) FROM auth_ressource WHERE ar_type = 'ldap' AND ar_enable = '1'
            SQL
    );
    $contactGroup = new CentreonContactgroup($pearDB);
    $messages = $contactGroup->syncWithLdapConfigGen();
    $refreshedCount = $contactGroup->getRefreshedLdapGroupCount();
    if ($enabledLdapCount === 0) {
        $xml->writeElement('info', _('No LDAP configuration enabled'));
    } elseif ($refreshedCount === 0 && $messages === []) {
        $xml->writeElement('info', _('No LDAP contact group to refresh'));
    } else {
        $xml->writeElement('info', sprintf(_('%d LDAP contact group(s) refreshed'), $refreshedCount));
    }
    $xml->startElement('messages');
    foreach ($messages as $message) {
        $xml->writeElement('message', $message);
    }
    $xml->endElement();
    $xml->writeElement('status', "<b><font color='green'>OK</font></b>");
    $xml->writeElement('statuscode', 0);
} catch (Throwable $exception) {
    $xml->writeElement('status', "<b><font color='red'>NOK</font></b>");
    $xml->writeElement('statuscode', 1);
    $xml->writeElement('error', $exception->getMessage());
}
$xml->endElement();

if (! headers_sent()) {
    header('Content-Type: application/xml');
    header('Cache-Control: no-cache, must-revalidate');
    header('Expires: 0');
}

$xml->output();
