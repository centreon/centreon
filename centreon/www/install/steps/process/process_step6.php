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
require __DIR__ . '/../../../include/common/common-Func.php';

use App\Shared\Infrastructure\Database\DatabaseTLSResolver;
use CentreonLegacy\Core\Install\Step\Step6;

$requiredParameters = [
    'db_configuration',
    'db_storage',
    'db_user',
    'db_password',
    'db_password_confirm',
];

$err = [
    'required' => [],
    'password' => true,
    'connection' => '',
    'use_vault' => false,
    'vault_error' => '',
];

$parameters = $input;

foreach ($parameters as $name => $value) {
    if (in_array($name, $requiredParameters) && trim($value) == '') {
        $err['required'][] = $name;
    }
}

if (array_key_exists('use_vault', $parameters)) {
    $err['use_vault'] = true;
}

if (! in_array('db_password', $err['required']) && ! in_array('db_password_confirm', $err['required'])
    && $parameters['db_password'] != $parameters['db_password_confirm']
) {
    $err['password'] = false;
}

try {
    if ($parameters['address'] == '') {
        $parameters['address'] = 'localhost';
    }
    if ($parameters['port'] == '') {
        $parameters['port'] = '3306';
    }
    if ($parameters['root_user'] == '') {
        $parameters['root_user'] = 'root';
    }
    $link = new PDO(
        'mysql:host=' . $parameters['address'] . ';port=' . $parameters['port'],
        $parameters['root_user'],
        $parameters['root_password'],
        DatabaseTLSResolver::getTLSOptions()
    );
    checkMariaDBPrerequisite($link);
    $link = null;
} catch (PDOException $e) {
    $driverCode = (int) ($e->errorInfo[1] ?? $e->getCode());
    if (in_array($driverCode, [1045, 1698], true)) {
        $err['connection_field'] = 'root_user';
        $err['connection'] = 'Access denied. Check the database administrator username and password.';
    } elseif (in_array($driverCode, [2002, 2003, 2005], true)) {
        $err['connection'] = 'Cannot reach the database server. Check the host, port and database service.';
    } else {
        $err['connection'] = 'Could not verify the connection to the database server.';
    }
} catch (DomainException $e) {
    $err['connection'] = 'This MariaDB version is too old for this Centreon release.';
}

if ($err['required'] === [] && $err['password'] && trim($err['connection']) == '') {
    $step = new Step6($dependencyInjector);
    unset($parameters['db_password_confirm']);
    $step->setDatabaseConfiguration($parameters);
}

return $err;
