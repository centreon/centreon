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

session_start();
define('STEP_NUMBER', 3);
$_SESSION['step'] = STEP_NUMBER;

require_once '../steps/functions.php';
require_once '../functions.php';
$template = getTemplate('templates');

require_once __DIR__ . '/../../../config/centreon.config.php';
require_once __DIR__ . '/../../class/centreonDB.class.php';

$db = new CentreonDB();
$res = $db->query("SELECT `value` FROM `informations` WHERE `key` = 'version'");
$row = $res->fetchRow();
$current = $row['value'];

$_SESSION['CURRENT_VERSION'] = $current;
// CURRENT_VERSION follows the scripts: the last step needs the version before the first one, even after an interruption.
$_SESSION['UPGRADE_FROM_VERSION'] ??= $current;

$pendingVersions = getPendingUpgradeVersions($current);

$template->assign('step', STEP_NUMBER);
$template->assign('current', $current);
$template->assign('next', getUpgradeTargetVersion(end($pendingVersions) ?: $current));
$template->display('content.tpl');
