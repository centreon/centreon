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

class Automatic
{
    /** @var Centreon */
    protected $centreon;

    /** @var CentreonDB */
    protected $dbCentstorage;

    /** @var CentreonDB */
    protected $dbCentreon;

    /** @var string */
    protected $centreonPath;

    /** @var string */
    protected $openTicketPath;

    /** @var Centreon_OpenTickets_Rule */
    protected $rule;

    /** @var string */
    protected $uniqId;

    /** @var string */
    protected $fullMacroName = '';

    /** @var array<string, int> */
    protected $registerProviders;

    /**
     * Constructor
     *
     * @param Centreon_OpenTickets_Rule $rule
     * @param string $centreonPath
     * @param string $openTicketPath
     * @param Centreon $centreon
     * @param CentreonDB $dbCentstorage
     * @param CentreonDB $dbCentreon
     * @return void
     */
    public function __construct($rule, $centreonPath, $openTicketPath, $centreon, $dbCentstorage, $dbCentreon)
    {
        global $register_providers;
        require_once $openTicketPath . 'providers/register.php';
        require_once $openTicketPath . 'providers/Abstract/AbstractProvider.class.php';

        $this->registerProviders = $register_providers;
        $this->rule = $rule;
        $this->centreonPath = $centreonPath;
        $this->openTicketPath = $openTicketPath;
        $this->centreon = $centreon;
        $this->dbCentstorage = $dbCentstorage;
        $this->dbCentreon = $dbCentreon;
        $this->uniqId = uniqid();
    }

    /**
     * Open a service ticket
     *
     * @param mixed $params
     * @return array
     */
    public function openService($params)
    {
        $ruleInfo = $this->getRuleInfo($params['rule_name']);
        $contact = $this->getContactInformation($params);
        $service = $this->getServiceInformation($params);

        $rv = $this->submitTicket($params, $ruleInfo, $contact, [], [$service]);
        $this->doChainRules($rv['chainRuleList'], $params, $contact, [], [$service]);

        $providerClass = $this->getProviderClass($ruleInfo);
        try {
            $macroName = $providerClass->getMacroTicketId();
            $this->setFullMacroName($macroName, 'service');
            $macroId = $this->getTicketMacroId('service', $service['service_id']);
            if (! is_null($macroId)) {
                $this->updateServiceMacro($rv['ticket_id'], $service['service_id'], $macroId);
            } elseif ($this->isServiceUnique($service['service_id'])) {
                $this->insertTicketInConfigDB('service', $rv['ticket_id'], $service['service_id']);
            }
        } catch (RepositoryException $e) {
            CentreonLog::create()->error(
                CentreonLog::TYPE_BUSINESS_LOG,
                'Failed to persist ticket macro in config DB for service ticket opening: ' . $e->getMessage(),
                exception: $e
            );
        }

        $this->externalServiceCommands($rv['providerClass'], $rv['ticket_id'], $contact, $service);

        return ['code' => 0, 'message' => 'Open ticket ' . $rv['ticket_id']];
    }

    /**
     * Open a host ticket
     *
     * @param mixed $params
     * @return array
     */
    public function openHost($params)
    {
        $ruleInfo = $this->getRuleInfo($params['rule_name']);
        $contact = $this->getContactInformation($params);
        $host = $this->getHostInformation($params);

        $rv = $this->submitTicket($params, $ruleInfo, $contact, [$host], []);
        $this->doChainRules($rv['chainRuleList'], $params, $contact, [$host], []);

        $providerClass = $this->getProviderClass($ruleInfo);
        try {
            $macroName = $providerClass->getMacroTicketId();
            $this->setFullMacroName($macroName, 'host');
            $macroId = $this->getTicketMacroId('host', $host['host_id']);

            if (! is_null($macroId)) {
                $this->updateHostMacro($rv['ticket_id'], $host['host_id'], $macroId);
            } else {
                $this->insertTicketInConfigDB('host', $rv['ticket_id'], $host['host_id']);
            }
        } catch (RepositoryException $e) {
            CentreonLog::create()->error(
                CentreonLog::TYPE_BUSINESS_LOG,
                'Failed to persist ticket macro in config DB for host ticket opening: ' . $e->getMessage(),
                exception: $e
            );
        }

        $this->externalHostCommands($rv['providerClass'], $rv['ticket_id'], $contact, $host);

        return ['code' => 0, 'message' => 'Open ticket ' . $rv['ticket_id']];
    }

    /**
     * Close a host ticket
     *
     * @param mixed $params
     * @return array
     */
    public function closeHost($params)
    {
        $ruleInfo = $this->getRuleInfo($params['rule_name']);
        $host = $this->getHostInformation($params);
        $providerClass = $this->getProviderClass($ruleInfo);
        $macroName = $providerClass->getMacroTicketId();
        $this->setFullMacroName($macroName, 'host');

        $ticketId = $this->getHostTicket($params, $macroName);

        $rv = ['code' => 0, 'message' => 'no ticket found for host: ' . $host['name']];

        if ($ticketId) {
            try {
                $closeMessage = $this->closeProviderTicket($providerClass, $ticketId);
                $this->changeMacroHost($macroName, $host);
                $this->updateHostMacro('', $host['host_id']);
                $rv = ['code' => 0, 'message' => $closeMessage];
            } catch (Exception $e) {
                $rv = ['code' => -1, 'message' => $e->getMessage()];
            }
        }

        return $rv;
    }

    /**
     * Close a service ticket
     *
     * @param mixed $params
     * @return array
     */
    public function closeService($params)
    {
        $ruleInfo = $this->getRuleInfo($params['rule_name']);
        $service = $this->getServiceInformation($params);
        $providerClass = $this->getProviderClass($ruleInfo);
        $macroName = $providerClass->getMacroTicketId();
        $this->setFullMacroName($macroName, 'service');

        $ticketId = $this->getServiceTicket($params, $macroName);

        $rv = ['code' => 0, 'message' => 'no ticket found for service: '
            . $service['host_name'] . ' ' . $service['description']];

        if ($ticketId) {
            try {
                $closeMessage = $this->closeProviderTicket($providerClass, $ticketId);
                $this->changeMacroService($macroName, $service);
                if ($this->isServiceUnique($service['service_id'])) {
                    $this->updateServiceMacro('', $service['service_id']);
                }
                $rv = ['code' => 0, 'message' => $closeMessage];
            } catch (Exception $e) {
                $rv = ['code' => -1, 'message' => $e->getMessage()];
            }
        }

        return $rv;
    }

    /**
     * Close a ticket with the provider, which reports an error with the status -1 instead of an exception
     *
     * @param AbstractProvider $providerClass
     * @param int|string $ticketId
     *
     * @throws Exception if the ticket is not closed and the rule does not allow to continue on error
     * @return string the message to return to the user
     */
    protected function closeProviderTicket($providerClass, $ticketId): string
    {
        $tickets = [$ticketId => ['status' => 0, 'msg_error' => null]];
        $providerClass->closeTicket($tickets);

        if ($tickets[$ticketId]['status'] !== -1) {
            return 'ticket ' . $ticketId . ' has been closed';
        }

        $errorMessage = 'ticket ' . $ticketId . ' could not be closed: ' . $tickets[$ticketId]['msg_error'];
        if (! $providerClass->doCloseTicketContinueOnError()) {
            throw new Exception($errorMessage);
        }

        return $errorMessage . ' (removed from Centreon only)';
    }

    /**
     * setFullMacroName: set the full ticket_id macro name ($_HOSTXXXXXXX$ or $_SERVICEXXXXXX$)
     *
     * @param string $macroName the name of the macro (TICKET_ID)
     * @param string $type the type of object (service or host)
     * @return void
     */
    protected function setFullMacroName(string $macroName, string $type): void
    {
        $this->fullMacroName = $type === 'host' ? '$_HOST' . $macroName . '$' : '$_SERVICE' . $macroName . '$';
    }

    /**
     * updateServiceMacro: set the value of the service ticketing macro in the config database
     *
     * @param string $ticketId the ticket id
     * @param int $serviceId the id of the service
     * @param int|null $macroId the macro id (avoids a redundant SELECT when already known)
     * @throws RepositoryException
     * @return void
     */
    protected function updateServiceMacro(string $ticketId, int $serviceId, ?int $macroId = null): void
    {
        if ($macroId === null) {
            // check if service has the macro set up
            $query = <<<'SQL'
                    SELECT svc_macro_id
                    FROM on_demand_macro_service
                    WHERE svc_macro_name = :macro_name AND svc_svc_id = :service_id
                SQL;

            try {
                $row = $this->dbCentreon->fetchAssociative($query, QueryParameters::create([
                    QueryParameter::string('macro_name', $this->fullMacroName),
                    QueryParameter::int('service_id', $serviceId),
                ]));
            } catch (CollectionException|ConnectionException|ValueObjectException $e) {
                CentreonLog::create()->error(
                    CentreonLog::TYPE_SQL,
                    'Error while fetching service macro: ' . $e->getMessage(),
                    exception: $e
                );

                throw new RepositoryException('Error while fetching service macro: ' . $e->getMessage(), previous: $e);
            }

            if (! $row) {
                return;
            }
            $macroId = (int) $row['svc_macro_id'];
        }

        $query = <<<'SQL'
                UPDATE on_demand_macro_service
                SET svc_macro_value = :macro_value
                WHERE svc_macro_id = :macro_id
            SQL;

        try {
            $this->dbCentreon->update($query, QueryParameters::create([
                QueryParameter::int('macro_id', $macroId),
                QueryParameter::string('macro_value', $ticketId),
            ]));
        } catch (CollectionException|ConnectionException|ValueObjectException $e) {
            CentreonLog::create()->error(
                CentreonLog::TYPE_SQL,
                'Error while updating service macro: ' . $e->getMessage(),
                exception: $e
            );

            throw new RepositoryException('Error while updating service macro: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * updateHostMacro: set the value of the host ticketing macro in the config database
     *
     * @param string $ticketId the ticket id
     * @param int $hostId the host id
     * @param int|null $macroId the macro id (avoids a redundant SELECT when already known)
     * @throws RepositoryException
     * @return void
     */
    protected function updateHostMacro(string $ticketId, int $hostId, ?int $macroId = null): void
    {
        if ($macroId === null) {
            $query = <<<'SQL'
                    SELECT host_macro_id
                    FROM on_demand_macro_host
                    WHERE host_macro_name = :macro_name AND host_host_id = :host_id
                SQL;

            try {
                $row = $this->dbCentreon->fetchAssociative($query, QueryParameters::create([
                    QueryParameter::string('macro_name', $this->fullMacroName),
                    QueryParameter::int('host_id', $hostId),
                ]));
            } catch (CollectionException|ConnectionException|ValueObjectException $e) {
                CentreonLog::create()->error(
                    CentreonLog::TYPE_SQL,
                    'Error while fetching host macro: ' . $e->getMessage(),
                    exception: $e
                );

                throw new RepositoryException('Error while fetching host macro: ' . $e->getMessage(), previous: $e);
            }

            if (! $row) {
                return;
            }
            $macroId = (int) $row['host_macro_id'];
        }

        $query = <<<'SQL'
                UPDATE on_demand_macro_host
                SET host_macro_value = :macro_value
                WHERE host_macro_id = :macro_id
            SQL;

        try {
            $this->dbCentreon->update($query, QueryParameters::create([
                QueryParameter::int('macro_id', $macroId),
                QueryParameter::string('macro_value', $ticketId),
            ]));
        } catch (CollectionException|ConnectionException|ValueObjectException $e) {
            CentreonLog::create()->error(
                CentreonLog::TYPE_SQL,
                'Error while updating host macro: ' . $e->getMessage(),
                exception: $e
            );

            throw new RepositoryException('Error while updating host macro: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * insertTicketInConfigDB: add a new macro entry for the ticket macro in the config db (with the ticket id value)
     *
     * @param string $type the object type (host or service)
     * @param string $ticketId the ticket id
     * @param int $objectId the id of the object (service id or host id)
     * @throws RepositoryException
     * @return void
     */
    protected function insertTicketInConfigDB(string $type, string $ticketId, int $objectId): void
    {
        try {
            $macroOrder = $this->getMaxOrder($type, $objectId);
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
            $this->dbCentreon->insert($query, QueryParameters::create([
                QueryParameter::string('ticket_id', $ticketId),
                QueryParameter::string('macro_name', $this->fullMacroName),
                QueryParameter::int('macro_order', $macroOrder),
                QueryParameter::int('object_id', $objectId),
            ]));
        } catch (CollectionException|ConnectionException|ValueObjectException $e) {
            CentreonLog::create()->error(
                CentreonLog::TYPE_SQL,
                'Error while inserting ticket macro in config DB: ' . $e->getMessage(),
                exception: $e
            );

            throw new RepositoryException('Error while inserting ticket macro in config DB: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * getMacroId : returns the id of a macro if it is sets directly on the host or service
     *
     * @param string $type the type of object (can be host or service)
     * @param int $objectId the id of the host or service
     * @throws RepositoryException
     * @return int|null the id of the macro if directly linked to the host or service
     */
    protected function getTicketMacroId(string $type, int $objectId): ?int
    {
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
            $row = $this->dbCentreon->fetchAssociative($query, QueryParameters::create([
                QueryParameter::int('object_id', $objectId),
                QueryParameter::string('macro_name', $this->fullMacroName),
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
     * getMaxOrder gets the order number for the next custom macro
     *
     * @param string $type the type of object (must be host or service)
     * @param int $objectId the id of the service or the host
     * @throws RepositoryException
     * @return int the next available order number
     */
    protected function getMaxOrder(string $type, int $objectId): int
    {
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
            $row = $this->dbCentreon->fetchAssociative($query, QueryParameters::create([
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
     * isServiceUnique checks if the service is linked to a single host (not to multiple hosts or to a hostgroup)
     *
     * @param int $serviceId the id of the service
     * @throws RepositoryException
     * @return bool
     */
    protected function isServiceUnique(int $serviceId): bool
    {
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
            $row = $this->dbCentreon->fetchAssociative($query, QueryParameters::create([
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

    /**
     * Get rule information
     *
     * @param string $name
     * @return array
     */
    protected function getRuleInfo($name)
    {
        $stmt = $this->dbCentreon->prepare(
            "SELECT rule_id, alias, provider_id FROM mod_open_tickets_rule
            WHERE alias = :alias AND activate = '1'"
        );
        $stmt->bindParam(':alias', $name, PDO::PARAM_STR);
        $stmt->execute();
        if (! ($ruleInfo = $stmt->fetch(PDO::FETCH_ASSOC))) {
            throw new Exception('Wrong parameter rule_id');
        }

        return $ruleInfo;
    }

    /**
     * Get contact information
     *
     * @param array $params
     * @return array
     */
    protected function getContactInformation($params)
    {
        $rv = ['alias' => '', 'email' => '', 'name' => ''];
        $dbResult = $this->dbCentreon->query(
            "SELECT
                contact_name as `name`,
                contact_alias as `alias`,
                contact_email as email
            FROM contact
            WHERE contact_id = '" . $this->centreon->user->user_id . "' LIMIT 1"
        );
        if (($row = $dbResult->fetch())) {
            $rv = $row;
        }

        if (isset($params['contact_name'])) {
            $row['name'] = $params['contact_name'];
        }
        if (isset($params['contact_alias'])) {
            $row['alias'] = $params['contact_alias'];
        }
        if (isset($params['contact_email'])) {
            $row['email'] = $params['contact_email'];
        }

        return $rv;
    }

    /**
     * Get service information
     *
     * @param mixed $params
     * @throws Exception
     * @return mixed
     */
    protected function getServiceInformation($params)
    {
        $query = 'SELECT
            services.*,
            hosts.address,
            hosts.state AS host_state,
            hosts.host_id,
            hosts.name AS host_name,
            hosts.instance_id
            FROM services, hosts
            WHERE services.host_id = :host_id AND
                services.service_id = :service_id AND
                services.host_id = hosts.host_id';
        if (! $this->centreon->user->admin) {
            $query
                .= ' AND EXISTS(
                SELECT * FROM centreon_acl WHERE centreon_acl.group_id IN ('
                . $this->centreon->user->groupListStr . ') AND '
                . '   centreon_acl.host_id = :host_id AND centreon_acl.service_id = :service_id)';
        }
        $stmt = $this->dbCentstorage->prepare($query);
        $stmt->bindParam(':host_id', $params['host_id'], PDO::PARAM_INT);
        $stmt->bindParam(':service_id', $params['service_id'], PDO::PARAM_INT);
        $stmt->execute();
        if (! ($service = $stmt->fetch(PDO::FETCH_ASSOC))) {
            throw new Exception('Wrong parameter host_id/service_id or acl');
        }

        $stmt = $this->dbCentstorage->prepare(
            'SELECT host_id, service_id, COUNT(*) AS num_metrics 
            FROM index_data, metrics 
            WHERE index_data.host_id = :host_id AND
                index_data.service_id = :service_id AND
                index_data.id = metrics.index_id 
            GROUP BY host_id, service_id'
        );
        $stmt->bindParam(':host_id', $params['host_id'], PDO::PARAM_INT);
        $stmt->bindParam(':service_id', $params['service_id'], PDO::PARAM_INT);
        $stmt->execute();
        $service['num_metrics'] = 0;
        if (($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            $service['num_metrics'] = $row['num_metrics'];
        }

        $service['service_state'] = $service['state'];

        if (isset($params['service_state'])) {
            $service['state_str'] = $params['service_state'];
        }

        $service['last_state_change_duration'] = CentreonDuration::toString(
            time() - $service['last_state_change']
        );
        $service['last_hard_state_change_duration'] = CentreonDuration::toString(
            time() - $service['last_hard_state_change']
        );

        if (isset($params['last_service_state_change'])) {
            $service['last_state_change_duration'] = CentreonDuration::toString(
                time() - $params['last_service_state_change']
            );
            $service['last_hard_state_change_duration'] = CentreonDuration::toString(
                time() - $params['last_service_state_change']
            );
        }
        if (isset($params['service_output'])) {
            $service['output'] = $params['service_output'];
        }
        if (isset($params['service_description'])) {
            $service['description'] = $params['service_description'];
        }
        if (isset($params['host_name'])) {
            $service['host_name'] = $params['host_name'];
        }
        if (isset($params['host_alias'])) {
            $service['host_alias'] = $params['host_alias'];
        }

        return $service;
    }

    /**
     * Get host information
     *
     * @param mixed $params
     * @throws Exception
     * @return mixed
     */
    protected function getHostInformation($params)
    {
        $query = 'SELECT * FROM hosts WHERE hosts.host_id = :host_id';
        if (! $this->centreon->user->admin) {
            $query
                .= ' AND EXISTS(
                SELECT * FROM centreon_acl WHERE centreon_acl.group_id IN ('
                . $this->centreon->user->groupListStr . ') AND '
                . '   centreon_acl.host_id = :host_id)';
        }
        $stmt = $this->dbCentstorage->prepare($query);
        $stmt->bindParam(':host_id', $params['host_id'], PDO::PARAM_INT);
        $stmt->execute();
        if (! ($host = $stmt->fetch(PDO::FETCH_ASSOC))) {
            throw new Exception('Wrong parameter host_id or acl');
        }

        $host['host_state'] = $host['state'];
        if (isset($params['host_state'])) {
            $host['state_str'] = $params['host_state'];
        }
        $host['last_state_change_duration'] = CentreonDuration::toString(
            time() - $host['last_state_change']
        );
        $host['last_hard_state_change_duration'] = CentreonDuration::toString(
            time() - $host['last_hard_state_change']
        );

        if (isset($params['last_host_state_change'])) {
            $host['last_state_change_duration'] = CentreonDuration::toString(
                time() - $params['last_host_state_change']
            );
            $host['last_hard_state_change_duration'] = CentreonDuration::toString(
                time() - $params['last_host_state_change']
            );
        }
        if (isset($params['host_output'])) {
            $host['output'] = $params['host_output'];
        }
        if (isset($params['host_name'])) {
            $host['name'] = $params['host_name'];
        }
        if (isset($params['host_alias'])) {
            $host['alias'] = $params['host_alias'];
        }

        return $host;
    }

    /**
     * Get provider class
     *
     * @param array $ruleInfo
     * @throws Exception
     * @return object
     */
    protected function getProviderClass($ruleInfo)
    {
        $providerName = null;
        foreach ($this->registerProviders as $name => $id) {
            if (isset($ruleInfo['provider_id']) && $id == $ruleInfo['provider_id']) {
                $providerName = $name;
                break;
            }
        }

        if (is_null($providerName)) {
            throw new Exception('Provider not exist');
        }

        $file = $this->openTicketPath . 'providers/' . $providerName . '/' . $providerName . 'Provider.class.php';
        if (! file_exists($file)) {
            throw new Exception('Provider not exist');
        }

        require_once $file;
        $classname = $providerName . 'Provider';
        $providerClass = new $classname(
            $this->rule,
            $this->centreonPath,
            $this->openTicketPath,
            $ruleInfo['rule_id'],
            null,
            $ruleInfo['provider_id'],
            $providerName
        );
        $providerClass->setUniqId($this->uniqId);

        return $providerClass;
    }

    /**
     * Get form values
     *
     * @param mixed $params
     * @param mixed $groups
     * @return array
     */
    protected function getForm($params, $groups)
    {
        $form = ['title' => 'automate'];
        if (isset($params['extra_properties']) && is_array($params['extra_properties'])) {
            foreach ($params['extra_properties'] as $key => $value) {
                $form[$key] = $value;
            }
        }

        foreach ($groups as $groupId => $groupEntry) {
            if (! isset($params['select'][$groupId])) {
                if (count($groupEntry['values']) == 1) {
                    foreach ($groupEntry['values'] as $key => $value) {
                        $form['select_' . $groupId] = $key . '___' . $value;
                        if (
                            isset($groupEntry['placeholder'], $groupEntry['placeholder'][$key])
                        ) {
                            $form['select_' . $groupId] .= '___' . $groupEntry['placeholder'][$key];
                        }
                    }
                }
                continue;
            }

            foreach ($groupEntry['values'] as $key => $value) {
                if (
                    $params['select'][$groupId] == $key
                    || $params['select'][$groupId] == $value
                    || (
                        isset($groupEntry['placeholder'], $groupEntry['placeholder'][$key])

                        && $params['select'][$groupId] == $groupEntry['placeholder'][$key]
                    )
                ) {
                    $form['select_' . $groupId] = $key . '___' . $value;
                    if (
                        isset($groupEntry['placeholder'], $groupEntry['placeholder'][$key])
                    ) {
                        $form['select_' . $groupId] .= '___' . $groupEntry['placeholder'][$key];
                    }
                }
            }
        }

        return $form;
    }

    /**
     * Submit provider ticket
     *
     * @param mixed $params
     * @param array $ruleInfo
     * @param array $contact
     * @param array $host
     * @param array $service
     * @return array
     */
    protected function submitTicket($params, $ruleInfo, $contact, $host, $service)
    {
        $providerClass = $this->getProviderClass($ruleInfo);

        // execute popup to get extra listing in cache
        $rv = $providerClass->getFormatPopup(
            [
                'title' => 'auto',
                'user' => [
                    'name' => $contact['name'],
                    'alias' => $contact['alias'],
                    'email' => $contact['email'],
                ],
            ],
            true
        );

        $form = $this->getForm($params, $rv['groups']);
        $providerClass->setForm($form);
        $rv = $providerClass->automateValidateFormatPopupLists();
        if ($rv['code'] == 1) {
            throw new Exception('please select ' . implode(', ', $rv['lists']));
        }

        // validate form
        $rv = $providerClass->submitTicket(
            $this->dbCentstorage,
            $contact,
            $host,
            $service
        );
        if ($rv['ticket_is_ok'] == 0) {
            throw new Exception('open ticket error');
        }
        $rv['chainRuleList'] = $providerClass->getChainRuleList();
        $rv['providerClass'] = $providerClass;

        return $rv;
    }

    /**
     * Do rule chaining
     *
     * @param array $chainRuleList
     * @param mixed $params
     * @param array $contact
     * @param array $host
     * @param array $service
     * @return void
     */
    protected function doChainRules($chainRuleList, $params, $contact, $host, $service)
    {
        $loopCheck = [];

        while (($ruleId = array_shift($chainRuleList))) {
            $ruleInfo = $this->rule->getAliasAndProviderId($ruleId);

            if (count($ruleInfo) == 0) {
                continue;
            }
            if (isset($loopCheck[$ruleInfo['provider_id']])) {
                continue;
            }
            $loopCheck[$ruleInfo['provider_id']] = 1;

            $rv = $this->submitTicket($params, $ruleInfo, $contact, $host, $service);

            array_unshift($chainRuleList, $rv['chainRuleList']);
        }
    }

    /**
     * Acknowledge, set macro and force check for a service
     *
     * @param object $providerClass
     * @param string $ticketId
     * @param array $contact
     * @param array $service
     * @return void
     */
    protected function externalServiceCommands($providerClass, $ticketId, $contact, $service)
    {
        require_once $this->centreonPath . 'www/class/centreonExternalCommand.class.php';

        $externalCmd = new CentreonExternalCommand();
        $methodExternalName = 'set_process_command';
        if (method_exists($externalCmd, $methodExternalName) == false) {
            $methodExternalName = 'setProcessCommand';
        }

        $command = 'CHANGE_CUSTOM_SVC_VAR;%s;%s;%s;%s';
        call_user_func_array(
            [$externalCmd, $methodExternalName],
            [
                sprintf(
                    $command,
                    $service['host_name'],
                    $service['description'],
                    $providerClass->getMacroTicketId(),
                    $ticketId
                ),
                $service['instance_id'],
            ]
        );

        if ($providerClass->doAck()) {
            $sticky = ! empty($this->centreon->optGen['monitoring_ack_sticky']) ? 2 : 1;
            $notify = ! empty($this->centreon->optGen['monitoring_ack_notify']) ? 1 : 0;
            $persistent = ! empty($this->centreon->optGen['monitoring_ack_persistent']) ? 1 : 0;

            $command = 'ACKNOWLEDGE_SVC_PROBLEM;%s;%s;%s;%s;%s;%s;%s';
            call_user_func_array(
                [$externalCmd, $methodExternalName],
                [
                    sprintf(
                        $command,
                        $service['host_name'],
                        $service['description'],
                        $sticky,
                        $notify,
                        $persistent,
                        $contact['alias'],
                        'open ticket: ' . $ticketId
                    ),
                    $service['instance_id'],
                ]
            );
        }

        if ($providerClass->doesScheduleCheck()) {
            $command = 'SCHEDULE_FORCED_SVC_CHECK;%s;%s;%d';
            call_user_func_array(
                [$externalCmd, $methodExternalName],
                [
                    sprintf(
                        $command,
                        $service['host_name'],
                        $service['description'],
                        time()
                    ),
                    $service['instance_id'],
                ]
            );
        }

        $externalCmd->write();
    }

    /**
     * Acknowledge, set macro and force check for a host
     *
     * @param object $providerClass
     * @param string $ticketId
     * @param array $contact
     * @param array $host
     * @return void
     */
    protected function externalHostCommands($providerClass, $ticketId, $contact, $host)
    {
        require_once $this->centreonPath . 'www/class/centreonExternalCommand.class.php';

        $externalCmd = new CentreonExternalCommand();
        $methodExternalName = 'set_process_command';
        if (method_exists($externalCmd, $methodExternalName) == false) {
            $methodExternalName = 'setProcessCommand';
        }

        $command = 'CHANGE_CUSTOM_HOST_VAR;%s;%s;%s';
        call_user_func_array(
            [$externalCmd, $methodExternalName],
            [
                sprintf(
                    $command,
                    $host['name'],
                    $providerClass->getMacroTicketId(),
                    $ticketId
                ),
                $host['instance_id'],
            ]
        );

        if ($providerClass->doAck()) {
            $sticky = ! empty($this->centreon->optGen['monitoring_ack_sticky']) ? 2 : 1;
            $notify = ! empty($this->centreon->optGen['monitoring_ack_notify']) ? 1 : 0;
            $persistent = ! empty($this->centreon->optGen['monitoring_ack_persistent']) ? 1 : 0;

            $command = 'ACKNOWLEDGE_HOST_PROBLEM;%s;%s;%s;%s;%s;%s';
            call_user_func_array(
                [$externalCmd, $methodExternalName],
                [
                    sprintf(
                        $command,
                        $host['name'],
                        $sticky,
                        $notify,
                        $persistent,
                        $contact['alias'],
                        'open ticket: ' . $ticketId
                    ),
                    $host['instance_id'],
                ]
            );
        }

        if ($providerClass->doesScheduleCheck()) {
            $command = 'SCHEDULE_FORCED_HOST_CHECK;%s;%d';
            call_user_func_array(
                [$externalCmd, $methodExternalName],
                [
                    sprintf(
                        $command,
                        $host['name'],
                        time()
                    ),
                    $host['instance_id'],
                ]
            );
        }

        $externalCmd->write();
    }

    /**
     * @param mixed $params
     * @param string $macroName
     * @return ?int $ticketId
     */
    protected function getHostTicket($params, $macroName)
    {
        $query = <<<'SQL'
                SELECT mot.ticket_value AS ticket_id
                FROM hosts h
                LEFT JOIN customvariables cv ON (h.host_id = cv.host_id
                AND (cv.service_id IS NULL or cv.service_id = 0)
                AND cv.name = :macro_name)
                LEFT JOIN mod_open_tickets mot ON
                    mot.ticket_value = CASE
                        WHEN cv.value LIKE 'raw::%' THEN SUBSTRING(cv.value, 6)
                        ELSE cv.value
                    END
                WHERE h.host_id = :host_id
            SQL;
        $stmt = $this->dbCentstorage->prepare($query);
        $stmt->bindParam(':macro_name', $macroName, PDO::PARAM_STR);
        $stmt->bindParam(':host_id', $params['host_id'], PDO::PARAM_INT);
        $stmt->execute();

        if (($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            $ticketId = $row['ticket_id'];
        }

        return $ticketId ?? null;
    }

    /**
     * @param mixed $params
     * @param string $macroName
     * @return ?int $ticketId
     */
    protected function getServiceTicket($params, $macroName)
    {
        $query = <<<'SQL'
                SELECT mot.ticket_value AS ticket_id
                FROM customvariables cv
                LEFT JOIN mod_open_tickets mot ON 
                    mot.ticket_value = CASE
                        WHEN cv.value LIKE 'raw::%' THEN SUBSTRING(cv.value, 6)
                        ELSE cv.value
                    END
                WHERE cv.service_id = :service_id
                    AND cv.host_id = :host_id
                    AND cv.name = :macro_name
            SQL;

        $stmt = $this->dbCentstorage->prepare($query);
        $stmt->bindParam(':service_id', $params['service_id'], PDO::PARAM_INT);
        $stmt->bindParam(':host_id', $params['host_id'], PDO::PARAM_INT);
        $stmt->bindParam(':macro_name', $macroName, PDO::PARAM_STR);

        $stmt->execute();

        if (($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            $ticketId = $row['ticket_id'];
        }

        return $ticketId ?? null;
    }

    /**
     * Reset the ticket custom macro for host
     *
     * @param string $macroName
     * @param array $host
     * @return void
     */
    protected function changeMacroHost($macroName, $host)
    {
        require_once $this->centreonPath . 'www/class/centreonExternalCommand.class.php';

        $externalCmd = new CentreonExternalCommand();
        $methodExternalName = 'set_process_command';
        if (method_exists($externalCmd, $methodExternalName) == false) {
            $methodExternalName = 'setProcessCommand';
        }

        $command = 'CHANGE_CUSTOM_HOST_VAR;%s;%s;%s';
        call_user_func_array(
            [$externalCmd, $methodExternalName],
            [
                sprintf(
                    $command,
                    $host['name'],
                    $macroName,
                    ''
                ),
                $host['instance_id'],
            ]
        );

        $externalCmd->write();
    }

    /**
     * Reset the ticket custom macro for service
     *
     * @param string $macroName
     * @param array $service
     * @return void
     */
    protected function changeMacroService($macroName, $service)
    {
        require_once $this->centreonPath . 'www/class/centreonExternalCommand.class.php';

        $externalCmd = new CentreonExternalCommand();
        $methodExternalName = 'set_process_command';
        if (method_exists($externalCmd, $methodExternalName) == false) {
            $methodExternalName = 'setProcessCommand';
        }

        $command = 'CHANGE_CUSTOM_SVC_VAR;%s;%s;%s;%s';
        call_user_func_array(
            [$externalCmd, $methodExternalName],
            [
                sprintf(
                    $command,
                    $service['host_name'],
                    $service['description'],
                    $macroName,
                    ''
                ),
                $service['instance_id'],
            ]
        );

        $externalCmd->write();
    }
}
