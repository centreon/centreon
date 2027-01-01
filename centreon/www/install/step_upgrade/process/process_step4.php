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
require_once __DIR__ . '/../../../../bootstrap.php';
require_once __DIR__ . '/../../steps/functions.php';
adoptUpgradeRunId();

$current = $_POST['current'];
$next = $_POST['next'];

try {
    $following = runPlatformUpdateTo((string) $next);
} catch (Throwable $e) {
    exitUpgradeProcess(1, $current, $next, $e->getMessage());
}

$_SESSION['CURRENT_VERSION'] = $next;
$okMsg = "<span style='color:#88b917;'>OK</span>";

exitUpgradeProcess(0, $next, $following, $okMsg);
