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
use Adaptation\Database\Connection\Exception\ConnectionException;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use Core\Common\Domain\Exception\CollectionException;
use Core\Common\Domain\Exception\RepositoryException;
use Core\Common\Domain\Exception\ValueObjectException;

function get_contact_information()
{
    global $db, $centreon_bg;

    $result = ['alias' => '', 'email' => '', 'name' => ''];
    $query = <<<'SQL'
            SELECT
                contact_name as `name`,
                contact_alias as `alias`,
                contact_email as email
            FROM contact
            WHERE contact_id = :contact_id LIMIT 1
        SQL;

    try {
        $row = $db->fetchAssociative($query, QueryParameters::create([
            QueryParameter::int('contact_id', (int) $centreon_bg->user_id),
        ]));
        if ($row) {
            $result = $row;
        }
    } catch (ConnectionException|CollectionException|ValueObjectException $e) {
        CentreonLog::create()->error(
            CentreonLog::TYPE_SQL,
            'Error while fetching contact information: ' . $e->getMessage(),
            exception: $e
        );

        throw new RepositoryException('Error while fetching contact information: ' . $e->getMessage(), previous: $e);
    }

    return $result;
}

function get_provider_class($rule_id)
{
    global
        $register_providers,
    $centreon_open_tickets_path,
    $rule,
    $centreon_path,
    $get_information;

    $provider = $rule->getAliasAndProviderId($rule_id);
    $provider_name = null;
    foreach ($register_providers as $name => $id) {
        if (isset($provider['provider_id']) && $id == $provider['provider_id']) {
            $provider_name = $name;
            break;
        }
    }

    if (is_null($provider_name)) {
        return null;
    }

    require_once $centreon_open_tickets_path . 'providers/' . $provider_name
        . '/' . $provider_name . 'Provider.class.php';
    $classname = $provider_name . 'Provider';
    $provider_class = new $classname(
        $rule,
        $centreon_path,
        $centreon_open_tickets_path,
        $rule_id,
        $get_information['form'],
        $provider['provider_id'],
        $provider_name
    );

    return $provider_class;
}

function do_chain_rules($rule_list, $db_storage, $contact_infos, $selected)
{
    $loop_check = [];

    while (($provider = array_shift($rule_list))) {
        $provider_class = get_provider_class($provider['Provider']);
        if (is_null($provider_class)) {
            continue;
        }
        if (isset($loop_check[$provider['Provider']])) {
            continue;
        }

        $loop_check[$provider['Provider']] = 1;
        $provider_class->submitTicket(
            $db_storage,
            $contact_infos,
            $selected['host_selected'],
            $selected['service_selected']
        );
        array_unshift($rule_list, $provider_class->getChainRuleList());
    }
}

/**
 * getMacroId : returns the id of a macro if it is sets directly on the host or service
 *
 * @param string $type the type of object (can be host or service)
 * @param string $macroName the name of the macro (usually TICKET_ID)
 * @param int $objectId the id of the host or service
 * @throws RepositoryException
 * @return int|null the id of the macro if directly linked to the host or service
 */
function getTicketMacroId(string $type, string $macroName, int $objectId): ?int
{
    global $db;

    if ($type === 'host') {
        $query = <<<'SQL'
                SELECT host_macro_id AS macro_id
                FROM on_demand_macro_host
                WHERE host_host_id = :object_id AND host_macro_name = :macro_name
            SQL;
    } else {
        $query = <<<'SQL'
                SELECT svc_macro_id AS macro_id
                FROM on_demand_macro_service
                WHERE svc_svc_id = :object_id AND svc_macro_name = :macro_name
            SQL;
    }

    try {
        $row = $db->fetchAssociative($query, QueryParameters::create([
            QueryParameter::int('object_id', $objectId),
            QueryParameter::string('macro_name', $macroName),
        ]));
    } catch (CollectionException|ConnectionException|ValueObjectException $e) {
        CentreonLog::create()->error(
            CentreonLog::TYPE_SQL,
            'Error while fetching ticket macro id: ' . $e->getMessage(),
            exception: $e
        );

        throw new RepositoryException('Error while fetching ticket macro id: ' . $e->getMessage(), previous: $e);
    }

    if ($row) {
        return (int) $row['macro_id'];
    }

    return null;
}

/**
 * Returns the description of the host's services that are in a problem state and that the user can access, so
 * they can be acknowledged together with the host
 *
 * @param CentreonDB $dbStorage the real-time database
 * @param int $hostId the id of the host
 * @param list<int>|null $accessGroupIds the user's access groups, null for an admin who sees every service
 * @throws RepositoryException
 * @return list<string>
 */
function getHostProblemServiceDescriptions(CentreonDB $dbStorage, int $hostId, ?array $accessGroupIds): array
{
    // A user without any access group cannot see any service
    if ($accessGroupIds === []) {
        return [];
    }

    $query = <<<'SQL'
            SELECT services.description
            FROM services
            WHERE services.host_id = :host_id AND services.enabled = 1 AND services.state <> 0
        SQL;
    $queryParameters = [QueryParameter::int('host_id', $hostId)];

    // Access to the host does not grant access to all its services: filter them like the service ticket selection
    if ($accessGroupIds !== null) {
        $accessGroupPlaceholders = [];
        foreach (array_values($accessGroupIds) as $index => $accessGroupId) {
            $accessGroupPlaceholders[] = ':access_group_' . $index;
            $queryParameters[] = QueryParameter::int('access_group_' . $index, (int) $accessGroupId);
        }
        $accessGroupList = implode(', ', $accessGroupPlaceholders);

        $query .= <<<SQL
                AND EXISTS (
                    SELECT 1 FROM centreon_acl
                    WHERE centreon_acl.group_id IN ({$accessGroupList})
                    AND centreon_acl.host_id = services.host_id
                    AND centreon_acl.service_id = services.service_id
                )
            SQL;
    }

    try {
        $descriptions = $dbStorage->fetchFirstColumn($query, QueryParameters::create($queryParameters));
    } catch (CollectionException|ConnectionException|ValueObjectException $e) {
        CentreonLog::create()->error(
            CentreonLog::TYPE_SQL,
            'Error while fetching the problem services of a host: ' . $e->getMessage(),
            ['host_id' => $hostId],
            $e
        );

        throw new RepositoryException(
            'Error while fetching the problem services of a host: ' . $e->getMessage(),
            ['host_id' => $hostId],
            $e
        );
    }

    return array_map('strval', $descriptions);
}

/**
 * updateMacroValue when a ticket is created it needs to also be stored in the on_demand_macro_xxx table
 *
 * @param string $type the type of object (can be host or service)
 * @param string $macroValue the value that is going to be updated
 * @param int $macroId the id of the macro that needs to be updated
 * @throws RepositoryException
 * @return void
 */
function updateMacroValue(string $type, string $macroValue, int $macroId): void
{
    global $db;

    if ($type === 'host') {
        $query = <<<'SQL'
                UPDATE on_demand_macro_host
                SET host_macro_value = :ticket_id
                WHERE host_macro_id = :macro_id
            SQL;
    } else {
        $query = <<<'SQL'
                UPDATE on_demand_macro_service
                SET svc_macro_value = :ticket_id
                WHERE svc_macro_id = :macro_id
            SQL;
    }

    try {
        $db->update($query, QueryParameters::create([
            QueryParameter::string('ticket_id', $macroValue),
            QueryParameter::int('macro_id', $macroId),
        ]));
    } catch (CollectionException|ConnectionException|ValueObjectException $e) {
        CentreonLog::create()->error(
            CentreonLog::TYPE_SQL,
            'Error while updating macro value: ' . $e->getMessage(),
            exception: $e
        );

        throw new RepositoryException('Error while updating macro value: ' . $e->getMessage(), previous: $e);
    }
}

/**
 * getMaxOrder gets the order number for the next custom macro
 *
 * @param string $type the type of object (must be host or service)
 * @param int $objectId the id of the service or the host
 * @throws RepositoryException
 * @return int the next available order number
 */
function getMaxOrder(string $type, int $objectId): int
{
    global $db;

    if ($type === 'host') {
        $query = <<<'SQL'
                SELECT MAX(macro_order) AS max
                FROM on_demand_macro_host
                WHERE host_host_id = :object_id
            SQL;
    } else {
        $query = <<<'SQL'
                SELECT MAX(macro_order) AS max
                FROM on_demand_macro_service
                WHERE svc_svc_id = :object_id
            SQL;
    }

    try {
        $row = $db->fetchAssociative($query, QueryParameters::create([
            QueryParameter::int('object_id', $objectId),
        ]));
    } catch (CollectionException|ConnectionException|ValueObjectException $e) {
        CentreonLog::create()->error(
            CentreonLog::TYPE_SQL,
            'Error while fetching max macro order: ' . $e->getMessage(),
            exception: $e
        );

        throw new RepositoryException('Error while fetching max macro order: ' . $e->getMessage(), previous: $e);
    }

    if ($row) {
        return is_null($row['max']) ? 0 : (int) $row['max'] + 1;
    }

    return 0;
}

/**
 * insertNewMacroValue add a new macro on the object (service/host)
 *
 * @param string $type the type of object (must be host or service)
 * @param string $macroName the name of the macro
 * @param string $macroValue the value of the macro
 * @param int $objectId the id of the service or the host
 * @throws RepositoryException
 * @return void
 */
function insertNewMacroValue(string $type, string $macroName, string $macroValue, int $objectId): void
{
    global $db;
    try {
        $macroOrder = getMaxOrder($type, $objectId);
    } catch (RepositoryException $e) {
        throw new RepositoryException('Error while fetching macro order before insert: ' . $e->getMessage(), previous: $e);
    }

    if ($type === 'host') {
        $query = <<<'SQL'
                INSERT INTO on_demand_macro_host (host_macro_name, host_macro_value, is_password, description, host_host_id, macro_order)
                VALUES (:macro_name, :ticket_id, NULL, '', :object_id, :macro_order)
            SQL;
    } else {
        $query = <<<'SQL'
                INSERT INTO on_demand_macro_service (svc_macro_name, svc_macro_value, is_password, description, svc_svc_id, macro_order)
                VALUES (:macro_name, :ticket_id, NULL, '', :object_id, :macro_order)
            SQL;
    }

    try {
        $db->insert($query, QueryParameters::create([
            QueryParameter::string('ticket_id', $macroValue),
            QueryParameter::int('object_id', $objectId),
            QueryParameter::string('macro_name', $macroName),
            QueryParameter::int('macro_order', $macroOrder),
        ]));
    } catch (CollectionException|ConnectionException|ValueObjectException $e) {
        CentreonLog::create()->error(
            CentreonLog::TYPE_SQL,
            'Error while inserting new macro value: ' . $e->getMessage(),
            exception: $e
        );

        throw new RepositoryException('Error while inserting new macro value: ' . $e->getMessage(), previous: $e);
    }
}

/**
 * isServiceUnique checks if the service is linked to a single host (not to multiple hosts or to a hostgroup)
 *
 * @param int $serviceId the id of the service
 * @throws RepositoryException
 * @return bool
 */
function isServiceUnique(int $serviceId): bool
{
    global $db;
    $query = <<<'SQL'
            SELECT count(*) AS duplicated_service
            FROM (
                (
                    SELECT 1
                    FROM host_service_relation
                    WHERE service_service_id = :service_id
                        AND hostgroup_hg_id IS NOT NULL
                ) UNION (
                    SELECT 1
                    FROM host_service_relation
                    WHERE service_service_id = :service_id
                        AND host_host_id IS NOT NULL
                    GROUP BY service_service_id HAVING COUNT(service_service_id) > 1
                )
            ) AS relation
        SQL;

    try {
        $row = $db->fetchAssociative($query, QueryParameters::create([
            QueryParameter::int('service_id', $serviceId),
        ]));
    } catch (CollectionException|ConnectionException|ValueObjectException $e) {
        CentreonLog::create()->error(
            CentreonLog::TYPE_SQL,
            'Error while checking service uniqueness: ' . $e->getMessage(),
            exception: $e
        );

        throw new RepositoryException('Error while checking service uniqueness: ' . $e->getMessage(), previous: $e);
    }

    if ($row) {
        return (int) $row['duplicated_service'] === 0;
    }

    return true;
}

$resultat = ['code' => 0, 'msg' => 'ok'];

// Load provider class
if (is_null($get_information['provider_id']) || is_null($get_information['form'])) {
    $resultat['code'] = 1;
    $resultat['msg'] = 'Please set provider_id or form';

    return;
}

$provider_name = null;
foreach ($register_providers as $name => $id) {
    if ($id == $get_information['provider_id']) {
        $provider_name = $name;
        break;
    }
}

if (is_null($provider_name)
    || ! file_exists(
        $centreon_open_tickets_path . 'providers/' . $provider_name . '/' . $provider_name . 'Provider.class.php'
    )
) {
    $resultat['code'] = 1;
    $resultat['msg'] = 'Please set a provider';

    return;
}
if (! isset($get_information['form']['widgetId'])
    || is_null($get_information['form']['widgetId'])
    || $get_information['form']['widgetId'] == ''
) {
    $resultat['code'] = 1;
    $resultat['msg'] = 'Please set widgetId';

    return;
}

require_once $centreon_open_tickets_path . 'providers/' . $provider_name . '/' . $provider_name . 'Provider.class.php';

$classname = $provider_name . 'Provider';
$centreon_provider = new $classname(
    $rule,
    $centreon_path,
    $centreon_open_tickets_path,
    $get_information['rule_id'],
    $get_information['form'],
    $get_information['provider_id'],
    $provider_name
);
$centreon_provider->setWidgetId($get_information['form']['widgetId']);
$centreon_provider->setUniqId($get_information['form']['uniqId']);

// We get Host or Service
require_once $centreon_path . 'www/class/centreonDuration.class.php';

$selected_values = explode(',', $get_information['form']['selection']);
$db_storage = new CentreonDB('centstorage');

$selected = $rule->loadSelection(
    $db_storage,
    (string) $get_information['form']['cmd'],
    (string) $get_information['form']['selection']
);

// Rules whose popup includes ack.ihtml send the user's choices; older rules keep the global defaults
if (isset($get_information['form']['ack_options_displayed'])) {
    $sticky = ! empty($get_information['form']['ack_sticky']) ? 2 : 1;
    $notify = ! empty($get_information['form']['ack_notify']) ? 1 : 0;
    $persistent = ! empty($get_information['form']['ack_persistent']) ? 1 : 0;
    $ackHostServices = ! empty($get_information['form']['ack_host_services']);
    $forceActiveChecks = ! empty($get_information['form']['ack_active_checks']);
} else {
    $sticky = ! empty($centreon->optGen['monitoring_ack_sticky']) ? 2 : 1;
    $notify = ! empty($centreon->optGen['monitoring_ack_notify']) ? 1 : 0;
    $persistent = ! empty($centreon->optGen['monitoring_ack_persistent']) ? 1 : 0;
    // Older rules never acknowledged the services of a host: keep that behavior
    $ackHostServices = false;
    // Older rules only force a check through the rule's "Schedule check" option
    $forceActiveChecks = false;
}

// The user can ask for a forced check with the acknowledgement, on top of the rule's "Schedule check" option
$scheduleForcedCheck = $centreon_provider->doesScheduleCheck()
    || ($centreon_provider->doAck() && $forceActiveChecks);
$ownTransaction = false;

try {
    $contact_infos = get_contact_information();
    $resultat['result'] = $centreon_provider->submitTicket(
        $db_storage,
        $contact_infos,
        $selected['host_selected'],
        $selected['service_selected']
    );

    if ($resultat['result']['ticket_is_ok'] == 1) {
        $macroName = $centreon_provider->getMacroTicketId();
        do_chain_rules($centreon_provider->getChainRuleList(), $db_storage, $contact_infos, $selected);

        require_once $centreon_path . 'www/class/centreonExternalCommand.class.php';
        $oreon = $_SESSION['centreon'];
        $external_cmd = new CentreonExternalCommand();
        $method_external_name = 'set_process_command';
        if (method_exists($external_cmd, $method_external_name) == false) {
            $method_external_name = 'setProcessCommand';
        }

        $ownTransaction = ! $db->isTransactionActive();
        if ($ownTransaction) {
            $db->startTransaction();
        }

        foreach ($selected['host_selected'] as $value) {
            $fullMacroName = '$_HOST' . $macroName . '$';
            $macroId = getTicketMacroId('host', $fullMacroName, $value['host_id']);

            if (! is_null($macroId)) {
                updateMacroValue('host', $resultat['result']['ticket_id'], $macroId);
            } else {
                insertNewMacroValue('host', $fullMacroName, $resultat['result']['ticket_id'], $value['host_id']);
            }

            $command = 'CHANGE_CUSTOM_HOST_VAR;%s;%s;%s';
            call_user_func_array(
                [$external_cmd, $method_external_name],
                [
                    sprintf(
                        $command,
                        $value['name'],
                        $macroName,
                        $resultat['result']['ticket_id']
                    ),
                    $value['instance_id'],
                ]
            );
            if ($centreon_provider->doAck()) {
                $command = 'ACKNOWLEDGE_HOST_PROBLEM;%s;%s;%s;%s;%s;%s';
                call_user_func_array(
                    [$external_cmd, $method_external_name],
                    [
                        sprintf(
                            $command,
                            $value['name'],
                            $sticky,
                            $notify,
                            $persistent,
                            $contact_infos['alias'],
                            'open ticket: ' . $resultat['result']['ticket_id']
                        ),
                        $value['instance_id'],
                    ]
                );
            }
            if ($centreon_provider->doAck() && $ackHostServices) {
                $accessGroupIds = $centreon_bg->is_admin
                    ? null
                    : $centreon_bg->access->getAccessGroups()->getIds();

                // The ticket already exists: a failed lookup must not cancel what follows, only skip these services
                try {
                    $serviceDescriptions = getHostProblemServiceDescriptions(
                        $db_storage,
                        (int) $value['host_id'],
                        $accessGroupIds
                    );
                } catch (RepositoryException $e) {
                    CentreonLog::create()->error(
                        CentreonLog::TYPE_BUSINESS_LOG,
                        'Services of the host not acknowledged after opening the ticket',
                        [
                            'host_id' => (int) $value['host_id'],
                            'ticket_id' => $resultat['result']['ticket_id'],
                        ],
                        $e
                    );
                    $serviceDescriptions = [];
                }

                foreach ($serviceDescriptions as $serviceDescription) {
                    $command = 'ACKNOWLEDGE_SVC_PROBLEM;%s;%s;%s;%s;%s;%s;%s';
                    call_user_func_array(
                        [$external_cmd, $method_external_name],
                        [
                            sprintf(
                                $command,
                                $value['name'],
                                $serviceDescription,
                                $sticky,
                                $notify,
                                $persistent,
                                $contact_infos['alias'],
                                'open ticket: ' . $resultat['result']['ticket_id']
                            ),
                            $value['instance_id'],
                        ]
                    );
                    if ($forceActiveChecks) {
                        call_user_func_array(
                            [$external_cmd, $method_external_name],
                            [
                                sprintf(
                                    'SCHEDULE_FORCED_SVC_CHECK;%s;%s;%d',
                                    $value['name'],
                                    $serviceDescription,
                                    time()
                                ),
                                $value['instance_id'],
                            ]
                        );
                    }
                }
            }
            if ($scheduleForcedCheck) {
                $command = 'SCHEDULE_FORCED_HOST_CHECK;%s;%d';
                call_user_func_array(
                    [$external_cmd, $method_external_name],
                    [
                        sprintf(
                            $command,
                            $value['name'],
                            time()
                        ),
                        $value['instance_id'],
                    ]
                );
            }
        }
        foreach ($selected['service_selected'] as $value) {
            $fullMacroName = '$_SERVICE' . $macroName . '$';
            $macroId = getTicketMacroId('service', $fullMacroName, $value['service_id']);
            $isUniqueService = isServiceUnique($value['service_id']);

            if ($isUniqueService) {
                if (! is_null($macroId)) {
                    updateMacroValue('service', $resultat['result']['ticket_id'], $macroId);
                } else {
                    insertNewMacroValue('service', $fullMacroName, $resultat['result']['ticket_id'], $value['service_id']);
                }
            }

            $command = 'CHANGE_CUSTOM_SVC_VAR;%s;%s;%s;%s';
            call_user_func_array(
                [$external_cmd, $method_external_name],
                [
                    sprintf(
                        $command,
                        $value['host_name'],
                        $value['description'],
                        $macroName,
                        $resultat['result']['ticket_id']
                    ),
                    $value['instance_id'],
                ]
            );
            if ($centreon_provider->doAck()) {
                $command = 'ACKNOWLEDGE_SVC_PROBLEM;%s;%s;%s;%s;%s;%s;%s';
                call_user_func_array(
                    [$external_cmd, $method_external_name],
                    [
                        sprintf(
                            $command,
                            $value['host_name'],
                            $value['description'],
                            $sticky,
                            $notify,
                            $persistent,
                            $contact_infos['alias'],
                            'open ticket: ' . $resultat['result']['ticket_id']
                        ),
                        $value['instance_id'],
                    ]
                );
            }
            if ($scheduleForcedCheck) {
                $command = 'SCHEDULE_FORCED_SVC_CHECK;%s;%s;%d';
                call_user_func_array(
                    [$external_cmd, $method_external_name],
                    [
                        sprintf(
                            $command,
                            $value['host_name'],
                            $value['description'],
                            time()
                        ),
                        $value['instance_id'],
                    ]
                );
            }
        }

        $external_cmd->write();
        if ($ownTransaction) {
            $db->commitTransaction();
        }
    }

    $centreon_provider->clearUploadFiles();
} catch (RepositoryException $e) {
    CentreonLog::create()->error(
        CentreonLog::TYPE_BUSINESS_LOG,
        'Error while submitting tickets: ' . $e->getMessage(),
        exception: $e
    );

    try {
        if ($ownTransaction && $db->isTransactionActive()) {
            $db->rollBackTransaction();
        }
    } catch (ConnectionException $rollbackException) {
        CentreonLog::create()->error(
            CentreonLog::TYPE_BUSINESS_LOG,
            'Failed to roll back transaction while submitting tickets: ' . $rollbackException->getMessage(),
            exception: $rollbackException
        );
    }

    $resultat['code'] = 1;
    $resultat['msg'] = $e->getMessage();
} catch (Throwable $e) {
    CentreonLog::create()->error(
        CentreonLog::TYPE_BUSINESS_LOG,
        'Unexpected error while submitting tickets: ' . $e->getMessage(),
        exception: $e
    );

    try {
        if ($ownTransaction && $db->isTransactionActive()) {
            $db->rollBackTransaction();
        }
    } catch (ConnectionException $rollbackException) {
        CentreonLog::create()->error(
            CentreonLog::TYPE_BUSINESS_LOG,
            'Failed to roll back transaction while submitting tickets: ' . $rollbackException->getMessage(),
            exception: $rollbackException
        );
    }

    $resultat['code'] = 1;
    $resultat['msg'] = $e->getMessage();
}
