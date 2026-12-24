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

declare(strict_types=1);

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use Adaptation\Log\LoggerUpgrade;
use Composer\InstalledVersions;

session_start();
require_once __DIR__ . '/../../steps/functions.php';
adoptUpgradeRunId();
require_once __DIR__ . '/../../../class/centreonDB.class.php';

set_time_limit(0);

// Unlocked while migrating: a refreshed step must not wait for the end of the run.
session_write_close();
$error = runDatabaseMigrations();

if ($error === null) {
    session_start();
    // Used by the last step: the migrations may record a later version than the legacy scripts.
    try {
        $db = new CentreonDB();
        $queryBuilder = $db->createQueryBuilder();
        $query = $queryBuilder
            ->select('`value`')
            ->from('`informations`')
            ->where($queryBuilder->expr()->equal('`key`', ':key'))
            ->getQuery();
        $version = $db->fetchOne($query, QueryParameters::create([QueryParameter::string('key', 'version')]));
        if (is_string($version) && $version !== '') {
            $_SESSION['CURRENT_VERSION'] = $version;
        }
    } catch (Throwable $exception) {
        LoggerUpgrade::create()->warning(
            InstalledVersions::getRootPackage()['pretty_version'],
            'Reading the version recorded by the migrations failed',
            $exception
        );
    }
}

echo json_encode($error === null
    ? ['result' => 0, 'msg' => "<span style='color:#88b917;'>OK</span>"]
    : ['result' => 1, 'msg' => "<span style='color:red;'>" . HtmlSanitizer::createFromString($error)->sanitize()->getString() . '</span>'], JSON_THROW_ON_ERROR);
