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
if (! isset($_SESSION['CURRENT_VERSION'])) {
    // The session expired: go back to the step that reads the version.
    header('Location: step3.php');

    exit;
}
define('STEP_NUMBER', 4);
define('MINIMUM_VERSION', '2.8.0-beta1');

$_SESSION['step'] = STEP_NUMBER;
require_once '../steps/functions.php';
require_once '../functions.php';
require_once __DIR__ . '/../../../config/centreon.config.php';
$template = getTemplate('templates');

$current = $_SESSION['CURRENT_VERSION'];

$template->assign('step', STEP_NUMBER);
$template->assign('current', $current);
$template->assign('isSupported', version_compare($current, MINIMUM_VERSION, '>='));
$template->assign('minimumVersion', MINIMUM_VERSION);
$template->assign('pendingVersions', getPendingUpgradeVersions($current));
$template->assign('logDirectory', _CENTREON_LOG_);
$template->assign('sqlDirectory', _CENTREON_PATH_ . 'www/install/sql/');
$template->display('content.tpl');
