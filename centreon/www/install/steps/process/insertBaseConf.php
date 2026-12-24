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
require_once '../functions.php';

use App\Kernel;
use App\MonitoringConfiguration\Infrastructure\Service\SnowflakePollerUidGenerator;
use App\Shared\Infrastructure\Database\DatabaseTLSResolver;
use CentreonModule\ServiceProvider;
use Core\AgentConfiguration\Application\UseCase\DeployDefaultAgentConfigurationForPoller\DeployDefaultAgentConfigurationForPoller;
use Core\AgentConfiguration\Application\UseCase\DeployDefaultAgentConfigurationForPoller\DeployDefaultAgentConfigurationForPollerRequest;
use Godruoyi\Snowflake\Snowflake;

$return = ['id' => 'baseconf', 'result' => 1, 'msg' => ''];

$factory = new CentreonLegacy\Core\Utils\Factory($dependencyInjector);
$utils = $factory->newUtils();
$step = new CentreonLegacy\Core\Install\Step\Step6($dependencyInjector);
$parameters = $step->getDatabaseConfiguration();

try {
    $link = new PDO(
        'mysql:host=' . $parameters['address'] . ';port=' . $parameters['port'],
        $parameters['root_user'],
        $parameters['root_password'],
        DatabaseTLSResolver::getTLSOptions()
    );
} catch (PDOException $e) {
    $return['msg'] = $e->getMessage();
    echo json_encode($return);

    exit;
}

// Inserted by an attempt that failed afterwards: Refresh skips what is already there.
$baseConfigurationInserted = false;
try {
    $baseConfigurationInserted = $link->query('use `' . $parameters['db_configuration'] . '`') !== false
        && $link->query("SELECT 1 FROM `informations` WHERE `key` = 'isCentral'")->fetchColumn() !== false;
} catch (PDOException) {
    // Not inserted yet.
}

if (! $baseConfigurationInserted) {
    /**
     * Create tables
     */
    try {
        $result = $link->query('use `' . $parameters['db_configuration'] . '`');
        if (! $result) {
            throw new Exception('Cannot access to "' . $parameters['db_configuration'] . '" database');
        }

        $macros = array_merge(
            $step->getBaseConfiguration(),
            $step->getDatabaseConfiguration(),
            $step->getAdminConfiguration(),
            $step->getEngineConfiguration(),
            $step->getBrokerConfiguration(),
            getGorgoneApiCredentialMacros(_CENTREON_ETC_ . '/../centreon-gorgone'),
        );

        $configurationDb = $dependencyInjector['configuration_db'];
        // One transaction: a failure leaves nothing for Refresh to replay.
        if ($link->query('SELECT 1 FROM `nagios_macro` LIMIT 1')->fetchColumn() === false) {
            resetEmptyTablesAutoIncrement($configurationDb, $parameters['db_configuration']);
            $configurationDb->startTransaction();
            try {
                $utils->executeSqlFile(__DIR__ . '/../../insertMacros.sql', $macros);
                $utils->executeSqlFile(__DIR__ . '/../../insertCommands.sql', $macros);
                $utils->executeSqlFile(__DIR__ . '/../../insertTimeperiods.sql', $macros);
                $utils->executeSqlFile(__DIR__ . '/../../var/baseconf/centreon-engine.sql', $macros);
                $utils->executeSqlFile(__DIR__ . '/../../var/baseconf/centreon-broker.sql', $macros);
                $utils->executeSqlFile(__DIR__ . '/../../insertTopology.sql', $macros);
                $utils->executeSqlFile(__DIR__ . '/../../insertBaseConf.sql', $macros);
                $configurationDb->commitTransaction();
            } catch (Throwable $exception) {
                if ($configurationDb->isTransactionActive()) {
                    $configurationDb->rollBackTransaction();
                }

                throw $exception;
            }
        }

        $snowflake = new Snowflake(0, 0);
        $snowflake->setStartTimeStamp(SnowflakePollerUidGenerator::CUSTOM_EPOCH_MS);
        $stmt = $link->prepare('UPDATE `nagios_server` SET `uid` = :uid WHERE `id` = 1');
        $stmt->bindValue(':uid', (int) $snowflake->id(), PDO::PARAM_INT);
        $stmt->execute();

        /**
         * @var CentreonModuleService
         */
        $moduleService = Centreon\LegacyContainer::getInstance()[ServiceProvider::CENTREON_MODULE];
        $widgets = $moduleService->getList(null, false, null, ['widget']);
        foreach ($widgets['widget'] as $widget) {
            if ($widget->isInternal() && ! $widget->isInstalled()) {
                // A widget left half installed would be taken as installed by Refresh.
                $configurationDb->startTransaction();
                try {
                    $moduleService->install($widget->getId(), 'widget');
                    $configurationDb->commitTransaction();
                } catch (Throwable $exception) {
                    if ($configurationDb->isTransactionActive()) {
                        $configurationDb->rollBackTransaction();
                    }

                    throw $exception;
                }
            }
        }
    } catch (Exception $e) {
        $return['msg'] = $e->getMessage();
        echo json_encode($return);

        exit;
    }

    $hostName = gethostname() ?: null;
    // Insert Central to 'platform_topology' table, as first server and parent of all others.
    $centralServerQuery = $link->query("SELECT `id`, `name` FROM nagios_server WHERE localhost = '1'");
    if ($row = $centralServerQuery->fetch()) {
        if ($link->query("SELECT 1 FROM `platform_topology` WHERE `type` = 'central'")->fetchColumn() === false) {
            $stmt = $link->prepare("
                INSERT INTO `platform_topology` (
                    `address`,
                    `central_address`,
                    `hostname`,
                    `name`,
                    `type`,
                    `parent_id`,
                    `server_id`,
                    `pending`
                ) VALUES (
                    :centralAddress,
                    :centralAddress,
                    :hostname,
                    :name,
                    'central',
                    NULL,
                    :id,
                    '0'
                )
            ");
            $stmt->bindValue(':centralAddress', $_SERVER['SERVER_ADDR'], PDO::PARAM_STR);
            $stmt->bindValue(':hostname', $hostName, PDO::PARAM_STR);
            $stmt->bindValue(':name', $row['name'], PDO::PARAM_STR);
            $stmt->bindValue(':id', (int) $row['id'], PDO::PARAM_INT);
            $stmt->execute();
        }

        // Skipped by the use case once the poller has an agent configuration.
        try {
            $kernel = Kernel::createForWeb();
            $deployAgentConfiguration = $kernel->getContainer()
                ->get(DeployDefaultAgentConfigurationForPoller::class);
            if (! $deployAgentConfiguration instanceof DeployDefaultAgentConfigurationForPoller) {
                CentreonLog::create()->warning(
                    CentreonLog::TYPE_BUSINESS_LOG,
                    'DeployDefaultAgentConfigurationForPoller service not found, skipping default agent configuration deployment'
                );
            } else {
                $request = new DeployDefaultAgentConfigurationForPollerRequest(
                    pollerId: $row['id'],
                    creatorId: 1,
                    creatorName: 'admin',
                );
                $deployAgentConfiguration($request);
            }
        } catch (Throwable $ex) {
            CentreonLog::create()->error(
                logTypeId: CentreonLog::TYPE_BUSINESS_LOG,
                message: 'An error occurred while deploying default agent configuration, skipping.',
                exception: $ex
            );
        }
    }

    // Create default poller token
    try {
        if ($link->query("SELECT 1 FROM `authentication_tokens` WHERE `token_name` = 'poller-default'")->fetchColumn() === false) {
            $tokenStatement = $link->prepare(
                <<<'SQL'
                    INSERT INTO `authentication_tokens`
                        (`token_string`, `token_name`, `creator_id`, `creator_name`, `encoding_key`, `is_revoked`, `creation_date`, `expiration_date`, `type`)
                    VALUES
                        (:token_string, 'poller-default', 1, 'admin', NULL, 0, :creation_date, NULL, 'poller')
                    SQL
            );
            $tokenStatement->bindValue(':token_string', Security\Encryption::generateRandomString());
            $tokenStatement->bindValue(':creation_date', time());
            $tokenStatement->execute();
        }
    } catch (Throwable $ex) {
        CentreonLog::create()->error(
            logTypeId: CentreonLog::TYPE_BUSINESS_LOG,
            message: 'An error occurred while creating the default poller token, skipping.',
            exception: $ex
        );
    }

    // Manage timezone
    $timezone = date_default_timezone_get();
    $statement = $link->prepare('SELECT timezone_id FROM timezone WHERE timezone_name= :timezone_name');
    $statement->bindValue(':timezone_name', $timezone, PDO::PARAM_STR);
    if (! $statement->execute()) {
        $return['msg'] = _('Cannot get timezone information');
        echo json_encode($return);

        exit;
    }
    if ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
        $timezoneId = $row['timezone_id'];
    } else {
        $timezoneId = '334'; // Europe/London timezone
    }
    if ($link->query("SELECT 1 FROM `options` WHERE `key` = 'gmt'")->fetchColumn() === false) {
        $statement = $link->prepare("INSERT INTO `options` (`key`, `value`) VALUES ('gmt', :value)");
        $statement->bindValue(':value', $timezoneId, PDO::PARAM_STR);
        $statement->execute();
    }

    // Generate random key for this instance and set it to be not central and not remote
    $informationsTableInsert = "INSERT INTO `informations` (`key`,`value`) VALUES
        ('isRemote', 'no'),
        ('isCentral', 'yes')";

    $link->exec($informationsTableInsert);
}

// One transaction: the relation tables have no key to refuse a replayed insert.
if ($link->query('SELECT 1 FROM `acl_groups` WHERE `acl_group_id` = 1')->fetchColumn() === false) {
    $configurationDb = $dependencyInjector['configuration_db'];
    $configurationDb->startTransaction();
    try {
        $utils->executeSqlFile(__DIR__ . '/../../insertACL.sql');
        $configurationDb->commitTransaction();
    } catch (Throwable $exception) {
        if ($configurationDb->isTransactionActive()) {
            $configurationDb->rollBackTransaction();
        }
        $return['msg'] = $exception->getMessage();
        echo json_encode($return, JSON_THROW_ON_ERROR);

        exit;
    }
}

// Get Centreon version
$res = $link->query("SELECT `value` FROM informations WHERE `key` = 'version'");
if (! $res) {
    $return['msg'] = _('Cannot get Centreon version');
    echo json_encode($return);

    exit;
}
$row = $res->fetch();
$step->setVersion($row['value']);

$return['result'] = 0;
echo json_encode($return);

exit;
