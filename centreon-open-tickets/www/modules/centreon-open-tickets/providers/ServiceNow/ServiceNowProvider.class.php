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

use Adaptation\Log\Enum\LogChannelEnum;
use Adaptation\Log\Logger;

/**
 * @phpstan-type TokenInfo array{
 *     instance: string,
 *     server_address: string,
 *     client_id: string,
 *     client_secret: string,
 *     username: string,
 *     password: string,
 *     proxy_address: string,
 *     proxy_port: string,
 *     proxy_username: string,
 *     proxy_password: string,
 *     peer_verify: bool,
 *     ca_cert_path: string,
 * }
 */
class ServiceNowProvider extends AbstractProvider
{
    public const SERVICENOW_LIST_CATEGORY = 20;
    public const SERVICENOW_LIST_SUBCATEGORY = 21;
    public const SERVICENOW_LIST_IMPACT = 22;
    public const SERVICENOW_LIST_URGENCY = 23;
    public const SERVICENOW_LIST_ASSIGNMENT_GROUP = 24;
    public const SERVICENOW_LIST_ASSIGNED_TO = 25;
    public const SERVICENOW_LIST_SEVERITY = 26;
    public const ARG_SHORT_DESCRIPTION = 1;
    public const ARG_COMMENTS = 2;
    public const ARG_IMPACT = 3;
    public const ARG_URGENCY = 4;
    public const ARG_CATEGORY = 5;
    public const ARG_SUBCATEGORY = 6;
    public const ARG_ASSIGNED_TO = 7;
    public const ARG_ASSIGNMENT_GROUP = 8;
    public const ARG_SEVERITY = 9;
    public const ARG_DESCRIPTION = 11;
    public const DEFAULT_SERVER_ADDRESS = 'service-now.com';
    public const DEFAULT_CREATE_ENDPOINT = '/api/now/v1/table/incident';

    /** Default url parameters of the requests getting the lists, they can be changed in the rule */
    public const DEFAULT_LIST_PARAMS = [
        'params_impact' => 'sysparm_fields=value,label,inactive'
            . '&sysparm_query=nameSTARTSWITHtask^elementSTARTSWITHimpact^inactive=false',
        'params_urgency' => 'sysparm_fields=value,label,inactive'
            . '&sysparm_query=nameSTARTSWITHincident^elementSTARTSWITHurgency^inactive=false',
        'params_severity' => 'sysparm_fields=value,label,inactive'
            . '&sysparm_query=nameSTARTSWITHincident^elementSTARTSWITHseverity^inactive=false',
        'params_category' => 'sysparm_fields=value,label,inactive'
            . '&sysparm_query=nameSTARTSWITHincident^elementSTARTSWITHcategory^inactive=false',
        'params_subcategory' => 'sysparm_fields=value,label,inactive'
            . '&sysparm_query=nameSTARTSWITHincident^elementSTARTSWITHsubcategory^inactive=false',
        'params_assignment_group' => 'sysparm_fields=sys_id,active,name&sysparm_query=active=true',
        'params_assigned_to' => 'sysparm_fields=sys_id,active,name&sysparm_query=active=true',
    ];

    protected $proxy_enabled = 1;

    protected $close_advanced = 1;

    /** @var array<int, string> */
    protected $internal_arg_name = [self::ARG_SHORT_DESCRIPTION => 'ShortDescription', self::ARG_COMMENTS => 'Comments', self::ARG_IMPACT => 'Impact', self::ARG_URGENCY => 'Urgency', self::ARG_CATEGORY => 'Category', self::ARG_SEVERITY => 'Severity', self::ARG_SUBCATEGORY => 'Subcategory', self::ARG_ASSIGNED_TO => 'AssignedTo', self::ARG_ASSIGNMENT_GROUP => 'AssignmentGroup', self::ARG_DESCRIPTION => 'Description'];

    /**
     * Validate the popup for submit a ticket
     */
    public function validateFormatPopup()
    {
        $result = ['code' => 0, 'message' => 'ok'];

        $this->validateFormatPopupLists($result);

        return $result;
    }

    /**
     * Test the service
     *
     * @param TokenInfo $info The post information from webservice
     *
     * @throws Exception if an argument is missing or if the authentication fails
     * @return bool
     */
    public static function test($info)
    {
        // Test arguments
        if (
            ! isset($info['instance'])
            || ! isset($info['clientId'])
            || ! isset($info['clientSecret'])
            || ! isset($info['username'])
            || ! isset($info['password'])
        ) {
            throw new Exception('Missing arguments.');
        }

        // Errors are not caught here so that the user knows why the test failed
        self::getAccessToken([
            'instance' => $info['instance'],
            'server_address' => $info['serverAddress'] ?? self::DEFAULT_SERVER_ADDRESS,
            'client_id' => $info['clientId'],
            'client_secret' => $info['clientSecret'],
            'username' => $info['username'],
            'password' => $info['password'],
            'proxy_address' => $info['proxyAddress'],
            'proxy_port' => $info['proxyPort'],
            'proxy_username' => $info['proxyUsername'],
            'proxy_password' => $info['proxyPassword'],
            'peer_verify' => $info['peerVerify'] ?? true,
            'ca_cert_path' => $info['caCertPath'] ?? '',
        ]);

        return true;
    }

    /**
     * The ticket value is "number_sysid" (or only "sysid" for older tickets), the url needs the sysid
     *
     * @param int|string $ticket_id
     * @param array<mixed> $data
     * @return false|string
     */
    public function getUrl($ticket_id, $data)
    {
        return parent::getUrl(preg_replace('/^.*_/', '', (string) $ticket_id), $data);
    }

    /**
     * Close the tickets in ServiceNow if the option is enabled
     *
     * @param array<mixed> $tickets
     * @return void
     */
    public function closeTicket(&$tickets): void
    {
        if ($this->doCloseTicket()) {
            foreach ($tickets as $k => $v) {
                try {
                    $this->callServiceNow('closeTicketServiceNow', ['ticket_id' => $k]);
                    $tickets[$k]['status'] = 2;
                } catch (Exception $e) {
                    $tickets[$k]['status'] = -1;
                    $tickets[$k]['msg_error'] = $e->getMessage();
                }
            }
        } else {
            parent::closeTicket($tickets);
        }
    }

    /**
     * Set the default extra data
     */
    protected function setDefaultValueExtra()
    {
        $this->default_data['server_address'] = self::DEFAULT_SERVER_ADDRESS;
        $this->default_data['create_endpoint'] = self::DEFAULT_CREATE_ENDPOINT;
        $this->default_data['close_state'] = '7';
        $this->default_data['close_code'] = '';
        $this->default_data['close_notes'] = 'Closed by Centreon';
        foreach (self::DEFAULT_LIST_PARAMS as $name => $listParams) {
            $this->default_data[$name] = $listParams;
        }

        $this->default_data['clones']['mappingTicket'] = [['Arg' => self::ARG_SHORT_DESCRIPTION, 'Value' => 'Issue {include file="file:$centreon_open_tickets_path/providers/'
            . 'Abstract/templates/display_title.ihtml"}'], ['Arg' => self::ARG_COMMENTS, 'Value' => '{$body}'], ['Arg' => self::ARG_ASSIGNED_TO, 'Value' => '{$select.servicenow_assigned_to.value}'], ['Arg' => self::ARG_ASSIGNMENT_GROUP, 'Value' => '{$select.servicenow_assignment_group.value}'], ['Arg' => self::ARG_IMPACT, 'Value' => '{$select.servicenow_impact.value}'], ['Arg' => self::ARG_URGENCY, 'Value' => '{$select.servicenow_urgency.value}'], ['Arg' => self::ARG_SEVERITY, 'Value' => '{$select.servicenow_severity.value}'], ['Arg' => self::ARG_CATEGORY, 'Value' => '{$select.servicenow_category.value}'], ['Arg' => self::ARG_SUBCATEGORY, 'Value' => '{$select.servicenow_subcategory.value}']];
    }

    /**
     * Add default data
     * @param mixed $body_html
     */
    protected function setDefaultValueMain($body_html = 0)
    {
        parent::setDefaultValueMain($body_html);

        $this->default_data['url'] = 'https://{$instance_name}.{$server_address}/'
            . 'nav_to.do?uri=incident.do?sys_id={$ticket_id}';

        $this->default_data['clones']['groupList'] = [['Id' => 'servicenow_category', 'Label' => _('Category'), 'Type' => self::SERVICENOW_LIST_CATEGORY, 'Filter' => '', 'Mandatory' => ''], ['Id' => 'servicenow_subcategory', 'Label' => _('Subcategory'), 'Type' => self::SERVICENOW_LIST_SUBCATEGORY, 'Filter' => '', 'Mandatory' => ''], ['Id' => 'servicenow_impact', 'Label' => _('Impact'), 'Type' => self::SERVICENOW_LIST_IMPACT, 'Filter' => '', 'Mandatory' => true], ['Id' => 'servicenow_urgency', 'Label' => _('Urgency'), 'Type' => self::SERVICENOW_LIST_URGENCY, 'Filter' => '', 'Mandatory' => true], ['Id' => 'servicenow_severity', 'Label' => _('Severity'), 'Type' => self::SERVICENOW_LIST_SEVERITY, 'Filter' => '', 'Mandatory' => ''], ['Id' => 'servicenow_assignment_group', 'Label' => _('Assignment group'), 'Type' => self::SERVICENOW_LIST_ASSIGNMENT_GROUP, 'Filter' => '', 'Mandatory' => ''], ['Id' => 'servicenow_assigned_to', 'Label' => _('Assigned to'), 'Type' => self::SERVICENOW_LIST_ASSIGNED_TO, 'Filter' => '', 'Mandatory' => '']];

        $this->default_data['message_confirm'] = str_replace(
            '{$ticket_id}',
            '{$ticket_id|regex_replace:"/_.*/":""}',
            $this->default_data['message_confirm']
        );
    }

    /**
     * Check the configuration form
     */
    protected function checkConfigForm()
    {
        $this->check_error_message = '';
        $this->check_error_message_append = '';
        $this->checkFormValue('instance_name', 'Please set a instance.');
        $this->checkFormValue('server_address', 'Please set a server address. (usually service-now.com)');
        $this->checkFormValue('client_id', 'Please set a OAuth2 client id.');
        $this->checkFormValue('client_secret', 'Please set a OAuth2 client secret.');
        $this->checkFormValue('username', 'Please set a OAuth2 username.');
        $this->checkFormValue('password', 'Please set a OAuth2 password.');
        $this->checkFormInteger('proxy_port', "'Proxy port' must be a number");
        $this->checkFormInteger('close_state', "'Close state' must be a number");

        $this->checkLists();

        if ($this->check_error_message != '') {
            throw new Exception($this->check_error_message);
        }
    }

    /**
     * Prepare the extra configuration block
     */
    protected function getConfigContainer1Extra()
    {
        $tpl = $this->initSmartyTemplate('providers/ServiceNow/templates');
        $tpl->assign('centreon_open_tickets_path', $this->centreon_open_tickets_path);
        $tpl->assign('img_brick', './modules/centreon-open-tickets/images/brick.png');
        $tpl->assign('header', ['servicenow' => _('Service Now')]);
        $tpl->assign('webServiceUrl', './api/internal.php');

        // Form
        $instance_name_html = '<input size="50" name="instance_name" type="text" value="'
            . $this->getFormValue('instance_name') . '" />';
        $server_address_html = '<input size="50" name="server_address" type="text" value="'
            . ($this->getFormValue('server_address') ?: self::DEFAULT_SERVER_ADDRESS) . '" />';
        $create_endpoint_html = '<input size="50" name="create_endpoint" type="text" value="'
            . ($this->getFormValue('create_endpoint') ?: self::DEFAULT_CREATE_ENDPOINT) . '" />';
        $closeState = $this->getFormValue('close_state');
        $close_state_html = '<input size="50" name="close_state" type="text" value="'
            . ($closeState !== '' ? $closeState : '7') . '" />';
        $close_code_html = '<input size="50" name="close_code" type="text" value="'
            . $this->getFormValue('close_code') . '" />';
        $close_notes_html = '<input size="50" name="close_notes" type="text" value="'
            . $this->getFormValue('close_notes') . '" />';
        $client_id_html = '<input size="50" name="client_id" type="text" value="'
            . $this->getFormValue('client_id') . '" />';
        $client_secret_html = '<input size="50" name="client_secret" type="password" value="'
            . $this->getFormValue('client_secret') . '" autocomplete="off" />';
        $username_html = '<input size="50" name="username" type="text" value="'
            . $this->getFormValue('username') . '" />';
        $password_html = '<input size="50" name="password" type="password" value="'
            . $this->getFormValue('password') . '" autocomplete="off" />';

        $array_form = ['instance_name' => ['label' => _('Instance name')
            . $this->required_field, 'html' => $instance_name_html], 'server_address' => ['label' => _('Server address')
            . $this->required_field, 'html' => $server_address_html], 'client_id' => ['label' => _('OAuth Client ID')
            . $this->required_field, 'html' => $client_id_html], 'client_secret' => ['label' => _('OAuth client secret')
            . $this->required_field, 'html' => $client_secret_html], 'username' => ['label' => _('OAuth username')
            . $this->required_field, 'html' => $username_html], 'password' => ['label' => _('OAuth password')
            . $this->required_field, 'html' => $password_html], 'create_endpoint' => ['label' => _('Create endpoint'), 'html' => $create_endpoint_html], 'close_state' => ['label' => _('Close state'), 'html' => $close_state_html], 'close_code' => ['label' => _('Close code'), 'html' => $close_code_html], 'close_notes' => ['label' => _('Close notes'), 'html' => $close_notes_html], 'mappingticket' => ['label' => _('Mapping ticket arguments')]];

        // Url parameters of the lists
        $listParamsLabels = [
            'params_impact' => _('Impact'),
            'params_urgency' => _('Urgency'),
            'params_severity' => _('Severity'),
            'params_category' => _('Category'),
            'params_subcategory' => _('Subcategory'),
            'params_assignment_group' => _('Assignment group'),
            'params_assigned_to' => _('Assigned to'),
        ];
        $array_form['list_params'] = [];
        foreach ($listParamsLabels as $name => $label) {
            $array_form['list_params'][] = ['label' => $label, 'html' => '<input size="120" name="' . $name
                . '" type="text" value="' . htmlentities($this->getListParams($name), ENT_QUOTES) . '" />'];
        }

        // mapping Ticket clone
        $mappingTicketValue_html = '<input id="mappingTicketValue_#index#" name="mappingTicketValue[#index#]" '
            . 'size="20"  type="text" />';
        $mappingTicketArg_html = '<select id="mappingTicketArg_#index#" name="mappingTicketArg[#index#]" '
            . 'type="select-one">'
        . '<option value="' . self::ARG_SHORT_DESCRIPTION . '">' . _('Short description') . '</options>'
        . '<option value="' . self::ARG_COMMENTS . '">' . _('Comments') . '</options>'
        . '<option value="' . self::ARG_IMPACT . '">' . _('Impact') . '</options>'
        . '<option value="' . self::ARG_URGENCY . '">' . _('Urgency') . '</options>'
        . '<option value="' . self::ARG_SEVERITY . '">' . _('Severity') . '</options>'
        . '<option value="' . self::ARG_CATEGORY . '">' . _('Category') . '</options>'
        . '<option value="' . self::ARG_SUBCATEGORY . '">' . _('Subcategory') . '</options>'
        . '<option value="' . self::ARG_ASSIGNED_TO . '">' . _('Assigned To') . '</options>'
        . '<option value="' . self::ARG_ASSIGNMENT_GROUP . '">' . _('Assignment Group') . '</options>'
        . '<option value="' . self::ARG_DESCRIPTION . '">' . _('Description') . '</options>'
        . '</select>';
        $array_form['mappingTicket'] = [['label' => _('Argument'), 'html' => $mappingTicketArg_html], ['label' => _('Value'), 'html' => $mappingTicketValue_html]];

        $tpl->assign('form', $array_form);
        $this->config['container1_html'] .= $tpl->fetch('conf_container1extra.ihtml');
        $this->config['clones']['mappingTicket'] = $this->getCloneValue('mappingTicket');
    }

    protected function getConfigContainer2Extra()
    {
    }

    /**
     * Add specific configuration field
     */
    protected function saveConfigExtra()
    {
        $this->save_config['simple']['instance_name'] = $this->submitted_config['instance_name'];
        $this->save_config['simple']['client_id'] = $this->submitted_config['client_id'];
        $this->save_config['simple']['client_secret'] = $this->submitted_config['client_secret'];
        $this->save_config['simple']['username'] = $this->submitted_config['username'];
        $this->save_config['simple']['password'] = $this->submitted_config['password'];
        $this->save_config['simple']['server_address'] = $this->submitted_config['server_address'];
        $this->save_config['simple']['create_endpoint'] = $this->submitted_config['create_endpoint'];
        $this->save_config['simple']['close_state'] = $this->submitted_config['close_state'];
        $this->save_config['simple']['close_code'] = $this->submitted_config['close_code'];
        $this->save_config['simple']['close_notes'] = $this->submitted_config['close_notes'];
        foreach (array_keys(self::DEFAULT_LIST_PARAMS) as $name) {
            $this->save_config['simple'][$name] = trim($this->submitted_config[$name] ?? '');
        }

        $this->save_config['clones']['mappingTicket'] = $this->getCloneSubmitted(
            'mappingTicket',
            ['Arg', 'Value']
        );
    }

    /**
     * Get the url parameters used to get a list, default ones are used if the rule has none
     *
     * @param string $name One of the DEFAULT_LIST_PARAMS keys
     * @return string
     */
    protected function getListParams($name)
    {
        return $this->getFormValue($name, false) ?: self::DEFAULT_LIST_PARAMS[$name];
    }

    /**
     * Append additional list
     *
     * @return string
     */
    protected function getGroupListOptions()
    {
        return '<option value="' . self::SERVICENOW_LIST_CATEGORY . '">ServiceNow category</options>'
          . '<option value="' . self::SERVICENOW_LIST_SUBCATEGORY . '">ServiceNow subcategory</options>'
          . '<option value="' . self::SERVICENOW_LIST_IMPACT . '">ServiceNow impact</options>'
          . '<option value="' . self::SERVICENOW_LIST_URGENCY . '">ServiceNow urgency</options>'
          . '<option value="' . self::SERVICENOW_LIST_SEVERITY . '">ServiceNow severity</options>'
          . '<option value="' . self::SERVICENOW_LIST_ASSIGNMENT_GROUP . '">ServiceNow assignment group</options>'
          . '<option value="' . self::SERVICENOW_LIST_ASSIGNED_TO . '">ServiceNow assigned to</options>';
    }

    protected function assignOtherServiceNow($entry, $method, &$groups_order, &$groups)
    {
        $groups[$entry['Id']] = ['label' => _($entry['Label']) . (
            isset($entry['Mandatory']) && $entry['Mandatory'] == 1 ? $this->required_field : ''
        ), 'sort' => (isset($entry['Sort']) && $entry['Sort'] == 1 ? 1 : 0)];
        $groups_order[] = $entry['Id'];

        // The key depends on the query, so that every session gets the new list when the rule is changed
        $listParams = array_map([$this, 'getListParams'], array_keys(self::DEFAULT_LIST_PARAMS));
        $cacheKey = $entry['Id'] . '_' . md5(serialize([$method, $entry['Filter'], $listParams]));

        try {
            $listValues = $this->getCache($cacheKey);
            if (is_null($listValues)) {
                $listValues = $this->callServiceNow($method, ['Filter' => $entry['Filter']]);
                $this->setCache($cacheKey, $listValues, 8 * 3600);
            }
        } catch (Exception $e) {
            $groups[$entry['Id']]['code'] = -1;
            $groups[$entry['Id']]['msg_error'] = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');

            return 0;
        }

        $groups[$entry['Id']]['values'] = $listValues;

        return $listValues;
    }

    /**
     * Add field in popin for create a ticket
     * @param mixed $entry
     * @param mixed $groups_order
     * @param mixed $groups
     */
    protected function assignOthers($entry, &$groups_order, &$groups)
    {
        if ($entry['Type'] == self::SERVICENOW_LIST_ASSIGNED_TO) {
            $listValues = $this->assignOtherServiceNow($entry, 'getListSysUser', $groups_order, $groups);
        } elseif ($entry['Type'] == self::SERVICENOW_LIST_ASSIGNMENT_GROUP) {
            $listValues = $this->assignOtherServiceNow($entry, 'getListSysUserGroup', $groups_order, $groups);
        } elseif ($entry['Type'] == self::SERVICENOW_LIST_IMPACT) {
            $listValues = $this->assignOtherServiceNow($entry, 'getListImpact', $groups_order, $groups);
        } elseif ($entry['Type'] == self::SERVICENOW_LIST_URGENCY) {
            $listValues = $this->assignOtherServiceNow($entry, 'getListUrgency', $groups_order, $groups);
        } elseif ($entry['Type'] == self::SERVICENOW_LIST_SEVERITY) {
            $listValues = $this->assignOtherServiceNow($entry, 'getListSeverity', $groups_order, $groups);
        } elseif ($entry['Type'] == self::SERVICENOW_LIST_CATEGORY) {
            $listValues = $this->assignOtherServiceNow($entry, 'getListCategory', $groups_order, $groups);
        } elseif ($entry['Type'] == self::SERVICENOW_LIST_SUBCATEGORY) {
            $listValues = $this->assignOtherServiceNow($entry, 'getListSubcategory', $groups_order, $groups);
        }
    }

    /**
     * Create a ticket
     *
     * @param CentreonDB $db_storage The centreon_storage database connection
     * @param string $contact The contact who open the ticket
     * @param array $host_problems The list of host issues link to the ticket
     * @param array $service_problems The list of service issues link to the ticket
     * @return array The status of action (
     *               'code' => int,
     *               'message' => string
     *               )
     */
    protected function doSubmit($db_storage, $contact, $host_problems, $service_problems)
    {
        $result = ['ticket_id' => null, 'ticket_error_message' => null, 'ticket_is_ok' => 0, 'ticket_time' => time()];

        $tpl = $this->initSmartyTemplate();

        $tpl->assign('centreon_open_tickets_path', $this->centreon_open_tickets_path);
        $tpl->assign('user', $contact);
        $tpl->assign('host_selected', $host_problems);
        $tpl->assign('service_selected', $service_problems);

        $this->assignSubmittedValues($tpl);

        $ticket_arguments = [];
        if (isset($this->rule_data['clones']['mappingTicket'])) {
            foreach ($this->rule_data['clones']['mappingTicket'] as $value) {
                $tpl->assign('string', $value['Value']);
                $result_str = $tpl->fetch('eval.ihtml');

                if ($result_str == '') {
                    $result_str = null;
                }

                $ticket_arguments[$this->internal_arg_name[$value['Arg']]] = $result_str;
            }
        }

        // Create ticket
        try {
            $data = $this->submitted_config;
            $data['ticket_arguments'] = $ticket_arguments;
            $resultInfo = $this->callServiceNow('createTicket', $data);
        } catch (Exception $e) {
            $result['ticket_error_message'] = 'Error during create ServiceNow ticket: '
    . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');

            return $result;
        }

        $this->saveHistory(
            $db_storage,
            $result,
            ['contact' => $contact, 'host_problems' => $host_problems, 'service_problems' => $service_problems, 'ticket_value' => $resultInfo['ticketId'] . '_' . $resultInfo['sysTicketId'], 'subject' => $ticket_arguments[
                $this->internal_arg_name[self::ARG_SHORT_DESCRIPTION]
            ], 'data_type' => self::DATA_TYPE_JSON, 'data' => json_encode($data)]
        );

        return $result;
    }

    /**
     * Get an access token
     *
     * @param TokenInfo $info
     * @return array The tokens
     */
    protected static function getAccessToken($info)
    {
        $url = 'https://' . $info['instance'] . '.' . $info['server_address'] . '/oauth_token.do';
        $postfields = 'grant_type=password';
        $postfields .= '&client_id=' . urlencode($info['client_id']);
        $postfields .= '&client_secret=' . urlencode($info['client_secret']);
        $postfields .= '&username=' . urlencode($info['username']);
        $postfields .= '&password=' . urlencode($info['password']);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postfields);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        self::setProxy($ch, $info);
        self::setSslOptions($ch, $info);

        $returnJson = curl_exec($ch);
        $hasToken = ! empty(json_decode($returnJson, true)['access_token']);
        $optionsToLog = [
            'apiAddress' => $url,
            'method' => 'POST',
            'headers' => ['Content-Type: application/x-www-form-urlencoded'],
            'httpCode' => curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'curlError' => curl_error($ch),
        ];
        // the payload only contains credentials
        if (! $hasToken) {
            Logger::create(LogChannelEnum::WEB)->error('[open-tickets][ServiceNow] cannot get the access token: ' . $returnJson, $optionsToLog);
        }
        if ($returnJson === false) {
            throw new Exception(curl_error($ch));
        }
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($status !== 200 || ! $hasToken) {
            // the response body is only written in the logs, it must not be sent to the user
            $error = json_decode($returnJson, true)['error'] ?? null;

            throw new Exception(
                'ServiceNow HTTP code ' . $status . (is_string($error) && $error !== '' ? ': ' . $error : '')
            );
        }
        curl_close($ch);

        $return = json_decode($returnJson, true);

        return ['accessToken' => $return['access_token'], 'refreshToken' => $return['refresh_token']];
    }

    /**
     * Refresh the access token
     *
     * @param mixed $refreshToken
     *
     * @throws Exception
     * @return array<string, mixed> The access token
     */
    protected function refreshToken($refreshToken)
    {
        $instance = $this->getFormValue('instance_name', false);
        $serverAddress = $this->getFormValue('server_address', false) ?: self::DEFAULT_SERVER_ADDRESS;
        $url = 'https://' . $instance . '.' . $serverAddress . '/oauth_token.do';
        $postfields = 'grant_type=refresh_token';
        $postfields .= '&client_id=' . urlencode(
            $this->getFormValue('client_id', false)
        );
        $postfields .= '&client_secret=' . urlencode(
            $this->getFormValue('client_secret', false)
        );
        $postfields .= '&refresh_token=' . $refreshToken;

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postfields);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $connection = ['proxy_address' => $this->getFormValue('proxy_address', false), 'proxy_port' => $this->getFormValue('proxy_port', false), 'proxy_username' => $this->getFormValue('proxy_username', false), 'proxy_password' => $this->getFormValue('proxy_password', false), 'peer_verify' => ($this->rule_data['peer_verify'] ?? 'yes') === 'yes', 'ca_cert_path' => $this->rule_data['ca_cert_path'] ?? ''];
        self::setProxy($ch, $connection);
        self::setSslOptions($ch, $connection);

        $returnJson = curl_exec($ch);
        $hasToken = ! empty(json_decode($returnJson, true)['access_token']);
        $optionsToLog = [
            'apiAddress' => $url,
            'method' => 'POST',
            'headers' => ['Content-Type: application/x-www-form-urlencoded'],
            'httpCode' => curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'curlError' => curl_error($ch),
        ];
        $this->logInfo('[open-tickets][ServiceNow] API call', [
            'method' => $optionsToLog['method'],
            'url' => $optionsToLog['apiAddress'],
            'httpCode' => $optionsToLog['httpCode'],
        ]);
        $this->logDebug('[open-tickets][ServiceNow][debug] access token refreshed, API response: '
            . ($hasToken ? '(credentials)' : $returnJson), $optionsToLog);
        // the payload only contains credentials
        if (! $hasToken) {
            $this->logger->error('[open-tickets][ServiceNow] cannot refresh the access token: ' . $returnJson, $optionsToLog);
        }
        if ($returnJson === false) {
            throw new Exception(curl_error($ch));
        }
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($status !== 200) {
            throw new Exception('ServiceNow HTTP code ' . $status . ': ' . $returnJson);
        }
        curl_close($ch);

        $return = json_decode($returnJson, true);

        return ['accessToken' => $return['access_token'], 'refreshToken' => $return['refresh_token']];
    }

    /**
     * Call a service now Rest webservices
     * @param mixed $methodName
     * @param mixed $params
     */
    protected function callServiceNow($methodName, $params = [])
    {
        $accessToken = $this->getCache('accessToken');
        $refreshToken = $this->getCache('refreshToken');
        if (is_null($refreshToken)) {
            $tokens = self::getAccessToken(
                ['instance' => $this->getFormValue('instance_name', false), 'server_address' => $this->getFormValue('server_address', false) ?: self::DEFAULT_SERVER_ADDRESS, 'client_id' => $this->getFormValue('client_id', false), 'client_secret' => $this->getFormValue('client_secret', false), 'username' => $this->getFormValue('username', false), 'password' => $this->getFormValue('password', false), 'proxy_address' => $this->getFormValue('proxy_address', false), 'proxy_port' => $this->getFormValue('proxy_port', false), 'proxy_username' => $this->getFormValue('proxy_username', false), 'proxy_password' => $this->getFormValue('proxy_password', false), 'peer_verify' => ($this->rule_data['peer_verify'] ?? 'yes') === 'yes', 'ca_cert_path' => $this->rule_data['ca_cert_path'] ?? '']
            );
            $this->logInfo('[open-tickets][ServiceNow] API call, new access token requested');
            $accessToken = $tokens['accessToken'];
            $this->setCache('accessToken', $tokens['accessToken'], 1600);
            $this->setCache('refreshToken', $tokens['refreshToken'], 8400);
        } elseif (is_null($accessToken)) {
            $tokens = $this->refreshToken($refreshToken);
            $accessToken = $tokens['accessToken'];
            $this->setCache('accessToken', $tokens['accessToken'], 1600);
            $this->setCache('refreshToken', $tokens['refreshToken'], 8400);
        }

        return $this->{$methodName}($params, $accessToken);
    }

    /**
     * Execute the http request
     *
     * @param string $uri The URI to call
     * @param string $accessToken The OAuth access token
     * @param string $method The http method
     * @param string $data The data to send, used in method POST, PUT, PATCH
     */
    protected function runHttpRequest($uri, $accessToken, $method = 'GET', $data = null)
    {
        $instance = $this->getFormValue('instance_name', false);
        $serverAddress = $this->getFormValue('server_address', false) ?: self::DEFAULT_SERVER_ADDRESS;
        // Parameters written in the rule are not url encoded
        $url = 'https://' . $instance . '.' . $serverAddress . str_replace([' ', '^'], ['%20', '%5E'], $uri);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt(
            $ch,
            CURLOPT_HTTPHEADER,
            ['Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer ' . $accessToken]
        );
        $connection = ['proxy_address' => $this->getFormValue('proxy_address', false), 'proxy_port' => $this->getFormValue('proxy_port', false), 'proxy_username' => $this->getFormValue('proxy_username', false), 'proxy_password' => $this->getFormValue('proxy_password', false), 'peer_verify' => ($this->rule_data['peer_verify'] ?? 'yes') === 'yes', 'ca_cert_path' => $this->rule_data['ca_cert_path'] ?? ''];
        self::setProxy($ch, $connection);
        self::setSslOptions($ch, $connection);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POST, 1);
            if (! is_null($data)) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        }

        if ($method === 'PATCH') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        }

        $optionsToLog = [
            'apiAddress' => $url,
            'method' => $method,
            'peerVerify' => $connection['peer_verify'],
            'caCertPath' => $connection['ca_cert_path'],
            // everything but the access token
            'headers' => ['Accept: application/json', 'Content-Type: application/json'],
        ];
        $this->logDebug('[open-tickets][ServiceNow][debug] API request, payload: ' . json_encode($data), $optionsToLog);

        $returnJson = curl_exec($ch);
        $optionsToLog['httpCode'] = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $optionsToLog['curlError'] = curl_error($ch);
        $result = json_decode($returnJson, true)['result'] ?? null;
        $this->logInfo('[open-tickets][ServiceNow] API call', [
            'method' => $optionsToLog['method'],
            'url' => $optionsToLog['apiAddress'],
            'httpCode' => $optionsToLog['httpCode'],
        ]);
        $this->logDebug('[open-tickets][ServiceNow][debug] API response: ' . $returnJson, $optionsToLog);
        if (
            $optionsToLog['httpCode'] < 200 || $optionsToLog['httpCode'] > 299
            || is_null($result)
            // ticket creation
            || ($method === 'POST' && (empty($result['sys_id']) || empty($result['number'])))
        ) {
            $this->logger->error(
                '[open-tickets][ServiceNow] unexpected API response: ' . $returnJson . ' | payload: ' . json_encode($data),
                $optionsToLog
            );
        }
        if ($returnJson === false) {
            throw new Exception(curl_error($ch));
        }
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($status < 200 || $status >= 300) {
            throw new Exception('ServiceNow HTTP code ' . $status . ': ' . $returnJson);
        }
        curl_close($ch);

        return json_decode($returnJson, true);
    }

    /**
     * Apply the "SSL Verify Peer" and "Certificate Authority Info" options of the rule
     *
     * @param CurlHandle $curl
     * @param array<string, mixed> $info
     * @return void
     */
    protected static function setSslOptions($curl, $info): void
    {
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, (bool) $info['peer_verify']);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, $info['peer_verify'] ? 2 : 0);
        if ($info['peer_verify'] && $info['ca_cert_path'] != '') {
            curl_setopt($curl, CURLOPT_CAINFO, $info['ca_cert_path']);
        }
    }

    /**
     * Get the list of user from ServiceNow for Assigned to
     *
     * @param array $params The parameters for filter (no used)
     * @param string $accessToken The access token
     * @return array The list of user
     */
    protected function getListSysUser($params, $accessToken)
    {
        $uri = '/api/now/table/sys_user?' . $this->getListParams('params_assigned_to');
        $result = $this->runHttpRequest($uri, $accessToken);

        $selected = [];
        foreach ($result['result'] as $entry) {
            if (($entry['active'] ?? 'true') === 'true') {
                if (! isset($params['Filter']) || is_null($params['Filter']) || $params['Filter'] == '') {
                    $selected[$entry['sys_id']] = $entry['name'];
                }
                if (preg_match('/' . $params['Filter'] . '/', $entry['name'])) {
                    $selected[$entry['sys_id']] = $entry['name'];
                }
            }
        }

        return $selected;
    }

    /**
     * Get the list of user group from ServiceNow for Assigned to
     *
     * @param array $params The parameters for filter (no used)
     * @param string $accessToken The access token
     * @return array The list of user group
     */
    protected function getListSysUserGroup($params, $accessToken)
    {
        $uri = '/api/now/table/sys_user_group?' . $this->getListParams('params_assignment_group');
        $result = $this->runHttpRequest($uri, $accessToken);

        $selected = [];
        foreach ($result['result'] as $entry) {
            if (($entry['active'] ?? 'true') === 'true') {
                if (! isset($params['Filter']) || is_null($params['Filter']) || $params['Filter'] == '') {
                    $selected[$entry['sys_id']] = $entry['name'];
                }
                if (preg_match('/' . $params['Filter'] . '/', $entry['name'])) {
                    $selected[$entry['sys_id']] = $entry['name'];
                }
            }
        }

        return $selected;
    }

    /**
     * Getting the list of impact from ServiceNow
     *
     * @param array $params The parameters for filter (no used)
     * @param string $accessToken The access token
     * @return array The list of impact
     */
    protected function getListImpact($params, $accessToken)
    {
        $uri = '/api/now/table/sys_choice?' . $this->getListParams('params_impact');
        $result = $this->runHttpRequest($uri, $accessToken);

        $selected = [];
        foreach ($result['result'] as $entry) {
            if (($entry['inactive'] ?? 'false') === 'false') {
                $entry['value'] ??= $entry['label'];
                if (! isset($params['Filter']) || is_null($params['Filter']) || $params['Filter'] == '') {
                    $selected[$entry['value']] = $entry['label'];
                }
                if (preg_match('/' . $params['Filter'] . '/', $entry['label'])) {
                    $selected[$entry['value']] = $entry['label'];
                }
            }
        }

        return $selected;
    }

    /**
     * Getting the list of urgency from ServiceNow
     *
     * @param array $params The parameters for filter (no used)
     * @param string $accessToken The access token
     * @return array The list of urgency
     */
    protected function getListUrgency($params, $accessToken)
    {
        $uri = '/api/now/table/sys_choice?' . $this->getListParams('params_urgency');
        $result = $this->runHttpRequest($uri, $accessToken);

        $selected = [];
        foreach ($result['result'] as $entry) {
            if (($entry['inactive'] ?? 'false') === 'false') {
                $entry['value'] ??= $entry['label'];
                if (! isset($params['Filter']) || is_null($params['Filter']) || $params['Filter'] == '') {
                    $selected[$entry['value']] = $entry['label'];
                }
                if (preg_match('/' . $params['Filter'] . '/', $entry['label'])) {
                    $selected[$entry['value']] = $entry['label'];
                }
            }
        }

        return $selected;
    }

    /**
     * Getting the list of severity from ServiceNow
     *
     * @param array $params The parameters for filter (no used)
     * @param string $accessToken The access token
     * @return array The list of urgency
     */
    protected function getListSeverity($params, $accessToken)
    {
        $uri = '/api/now/table/sys_choice?' . $this->getListParams('params_severity');
        $result = $this->runHttpRequest($uri, $accessToken);

        $selected = [];
        foreach ($result['result'] as $entry) {
            if (($entry['inactive'] ?? 'false') === 'false') {
                $entry['value'] ??= $entry['label'];
                if (! isset($params['Filter']) || is_null($params['Filter']) || $params['Filter'] == '') {
                    $selected[$entry['value']] = $entry['label'];
                }
                if (preg_match('/' . $params['Filter'] . '/', $entry['label'])) {
                    $selected[$entry['value']] = $entry['label'];
                }
            }
        }

        return $selected;
    }

    /**
     * Getting the list of category from ServiceNow
     *
     * @param array $params The parameters for filter (no used)
     * @param string $accessToken The access token
     * @return array The list of category
     */
    protected function getListCategory($params, $accessToken)
    {
        $uri = '/api/now/table/sys_choice?' . $this->getListParams('params_category');
        $result = $this->runHttpRequest($uri, $accessToken);

        $selected = [];
        foreach ($result['result'] as $entry) {
            if (($entry['inactive'] ?? 'false') === 'false') {
                $entry['value'] ??= $entry['label'];
                if (! isset($params['Filter']) || is_null($params['Filter']) || $params['Filter'] == '') {
                    $selected[$entry['value']] = $entry['label'];
                }
                if (preg_match('/' . $params['Filter'] . '/', $entry['label'])) {
                    $selected[$entry['value']] = $entry['label'];
                }
            }
        }

        return $selected;
    }

    /**
     * Getting the list of subcategory from ServiceNow
     *
     * @param array $params The parameters for filter (no used)
     * @param string $accessToken The access token
     * @return array The list of subcategory
     */
    protected function getListSubcategory($params, $accessToken)
    {
        $uri = '/api/now/table/sys_choice?' . $this->getListParams('params_subcategory');
        $result = $this->runHttpRequest($uri, $accessToken);

        $selected = [];
        foreach ($result['result'] as $entry) {
            if (($entry['inactive'] ?? 'false') === 'false') {
                $entry['value'] ??= $entry['label'];
                if (! isset($params['Filter']) || is_null($params['Filter']) || $params['Filter'] == '') {
                    $selected[$entry['value']] = $entry['label'];
                }
                if (preg_match('/' . $params['Filter'] . '/', $entry['label'])) {
                    $selected[$entry['value']] = $entry['label'];
                }
            }
        }

        return $selected;
    }

    protected function createTicket($params, $accessToken)
    {
        $uri = $this->getFormValue('create_endpoint', false) ?: self::DEFAULT_CREATE_ENDPOINT;
        $impacts = explode('___', $params['ticket_arguments'][$this->internal_arg_name[self::ARG_IMPACT]], 2);
        $urgencies = explode('___', $params['ticket_arguments'][$this->internal_arg_name[self::ARG_URGENCY]], 2);
        $severities = explode('___', $params['ticket_arguments'][$this->internal_arg_name[self::ARG_SEVERITY]], 2);
        $data = ['impact' => $impacts[0], 'urgency' => $urgencies[0], 'severity' => $severities[0], 'short_description' => $params['ticket_arguments'][
            $this->internal_arg_name[self::ARG_SHORT_DESCRIPTION]
        ]];
        if (isset($params['ticket_arguments'][$this->internal_arg_name[self::ARG_CATEGORY]])) {
            $category = explode(
                '___',
                $params['ticket_arguments'][$this->internal_arg_name[self::ARG_CATEGORY]],
                2
            );
            $data['category'] = $category[0];
        }
        if (isset($params['ticket_arguments'][$this->internal_arg_name[self::ARG_SUBCATEGORY]])) {
            $subcategory = explode(
                '___',
                $params['ticket_arguments'][$this->internal_arg_name[self::ARG_SUBCATEGORY]],
                2
            );
            $data['subcategory'] = $subcategory[0];
        }
        if (isset($params['ticket_arguments'][$this->internal_arg_name[self::ARG_ASSIGNED_TO]])) {
            $assignedTo = explode(
                '___',
                $params['ticket_arguments'][$this->internal_arg_name[self::ARG_ASSIGNED_TO]],
                2
            );
            $data['assigned_to'] = $assignedTo[0];
        }
        if (isset($params['ticket_arguments'][$this->internal_arg_name[self::ARG_ASSIGNMENT_GROUP]])) {
            $assignmentGroup = explode(
                '___',
                $params['ticket_arguments'][$this->internal_arg_name[self::ARG_ASSIGNMENT_GROUP]],
                2
            );
            $data['assignment_group'] = $assignmentGroup[0];
        }
        if (isset($params['ticket_arguments'][$this->internal_arg_name[self::ARG_COMMENTS]])) {
            $data['comments'] = $params['ticket_arguments'][$this->internal_arg_name[self::ARG_COMMENTS]];
        }
        if (isset($params['ticket_arguments'][$this->internal_arg_name[self::ARG_DESCRIPTION]])) {
            $data['description'] = $params['ticket_arguments'][$this->internal_arg_name[self::ARG_DESCRIPTION]];
        }

        // Custom fields: the id of the list is "opt_<ServiceNow field>"
        // and the submitted value is "0___value___label", we keep "value"
        foreach ($params as $id => $value) {
            if (
                preg_match('/^select_opt_(.+)$/', $id, $field)
                && preg_match('/^[0-9]+___(.*?)(?:___.*)?$/', $value, $customFieldValue)
            ) {
                $data[$field[1]] = $customFieldValue[1];
            }
        }

        $result = $this->runHttpRequest($uri, $accessToken, 'POST', $data);

        if (empty($result['result']['sys_id']) || empty($result['result']['number'])) {
            throw new Exception(
                'ServiceNow did not return the ticket identifiers (sys_id and number)'
            );
        }

        return ['sysTicketId' => $result['result']['sys_id'], 'ticketId' => $result['result']['number']];
    }

    /**
     * Close a ticket in ServiceNow
     *
     * @param array{ticket_id: int|string} $params
     * @param string $accessToken The access token
     * @return void
     */
    protected function closeTicketServiceNow($params, $accessToken): void
    {
        $sysId = preg_replace('/^.*_/', '', (string) $params['ticket_id']);
        $closeState = $this->getFormValue('close_state', false);
        $data = [
            'state' => $closeState !== '' ? $closeState : '7',
            'close_notes' => $this->getFormValue('close_notes', false) ?: 'Closed by Centreon',
        ];
        $closeCode = $this->getFormValue('close_code', false);
        if ($closeCode != '') {
            $data['close_code'] = $closeCode;
        }

        $this->runHttpRequest('/api/now/v1/table/incident/' . $sysId, $accessToken, 'PATCH', $data);
    }
}
