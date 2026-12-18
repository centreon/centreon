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

use Core\ActionLog\Domain\Model\ActionLog;

require_once __DIR__ . '/centreonAuth.class.php';

/**
 * Class
 *
 * @class CentreonLogAction
 */
class CentreonLogAction
{
    /**
     * Const use to keep the changelog mechanism with hidden password values
     */
    public const PASSWORD_BEFORE = '*******';
    public const PASSWORD_AFTER = CentreonAuth::PWS_OCCULTATION;

    /** @var CentreonUser */
    protected $logUser;

    /** @var array */
    protected $uselessKey = [];

    /**
     * CentreonLogAction constructor
     *
     * @param CentreonUser $usr
     */
    public function __construct($usr)
    {
        $this->logUser = $usr;
        $this->uselessKey['submitA'] = 1;
        $this->uselessKey['submitC'] = 1;
        $this->uselessKey['o'] = 1;
        $this->uselessKey['initialValues'] = 1;
        $this->uselessKey['centreon_token'] = 1;
        $this->uselessKey['resource'] = 1;
        $this->uselessKey['plugins'] = 1;
    }

    /**
     * @param string|int $logId
     * @param array $fields
     *
     * @throws PDOException
     * @return void
     */
    public function insertFieldsNameValue($logId, $fields): void
    {
        global $pearDBO;

        $query = 'INSERT INTO `log_action_modification` (field_name, field_value, action_log_id) VALUES ';
        $values = [];
        $index = 0;
        foreach ($fields as $field_key => $field_value) {
            $values[] = '(:field_key_' . $index . ', :field_value_' . $index . ', :logId)';
            $index++;
        }
        $query .= implode(', ', $values);
        $statement = $pearDBO->prepare($query);
        $index = 0;
        foreach ($fields as $field_key => $field_value) {
            $key = CentreonDB::escape($field_key);
            $value = CentreonDB::escape($field_value);
            $statement->bindValue(':field_key_' . $index, $key);
            $statement->bindValue(':field_value_' . $index, $value);
            $statement->bindValue(':logId', $logId, PDO::PARAM_INT);
            $index++;
        }
        $statement->execute();
    }

    /**
     * Inserts logs : add, delete or modification of an object
     *
     * @param $object_type
     * @param $object_id
     * @param $object_name
     * @param $action_type
     * @param $fields
     *
     * @throws PDOException
     * @return void
     */
    public function insertLog($object_type, $object_id, $object_name, $action_type, $fields = null): void
    {
        global $pearDBO;

        // Check if audit log option is activated
        $optLogs = $pearDBO->query('SELECT 1 AS REALTIME, audit_log_option FROM `config`');
        $auditLog = $optLogs->fetchRow();

        if (($auditLog) && ($auditLog['audit_log_option'] == '1')) {
            $str_query = "INSERT INTO `log_action`
                (action_log_date, object_type, object_id, object_name, action_type, log_contact_id)
                VALUES ('" . time() . "', :object_type, :object_id, :object_name, :action_type, :user_id)";
            $statement1 = $pearDBO->prepare($str_query);
            $statement1->bindValue(':object_type', $object_type);
            $statement1->bindValue(':object_id', $object_id, PDO::PARAM_INT);
            $statement1->bindValue(':object_name', $object_name);
            $statement1->bindValue(':action_type', $action_type);
            $statement1->bindValue(':user_id', $this->logUser->user_id, PDO::PARAM_INT);
            $statement1->execute();
            $statement2 = $pearDBO->prepare('SELECT MAX(action_log_id) FROM `log_action`');
            $statement2->execute();
            $logId = $statement2->fetch(PDO::FETCH_ASSOC);
            if ($fields) {
                $this->insertFieldsNameValue($logId['MAX(action_log_id)'], $fields);
            }
        }
    }

    /**
     * @param $id
     *
     * @throws PDOException
     * @return mixed
     */
    public function getContactname($id): mixed
    {
        global $pearDB;

        $DBRESULT = $pearDB->prepare(
            'SELECT contact_name FROM `contact` WHERE contact_id = :contact_id LIMIT 1'
        );
        $DBRESULT->bindValue(':contact_id', $id, PDO::PARAM_INT);
        $DBRESULT->execute();
        /** @var $name */
        while ($data = $DBRESULT->fetch(PDO::FETCH_ASSOC)) {
            $name = $data['contact_name'];
        }
        $DBRESULT->closeCursor();

        return $name;
    }

    /**
     * returns the list of actions ("create","delete","change","mass change", "enable", "disable")
     *
     * @param $id
     * @param $object_type
     *
     * @throws PDOException
     * @return array
     */
    public function listAction($id, $object_type): array
    {
        global $pearDBO;
        $list_actions = [];
        $i = 0;

        $statement = $pearDBO->prepare(
            'SELECT *
                FROM log_action
                WHERE object_id =:id
                AND object_type = :object_type ORDER BY action_log_date DESC'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->bindValue(':object_type', $object_type);
        $statement->execute();
        while ($data = $statement->fetch(PDO::FETCH_ASSOC)) {
            $list_actions[$i]['action_log_id'] = $data['action_log_id'];
            $list_actions[$i]['action_log_date'] = date('Y/m/d H:i', $data['action_log_date']);
            $list_actions[$i]['object_type'] = $data['object_type'];
            $list_actions[$i]['object_id'] = $data['object_id'];
            $list_actions[$i]['object_name'] = HtmlSanitizer::createFromString($data['object_name'])->sanitize()->getString();
            $list_actions[$i]['action_type'] = $this->replaceActiontype($data['action_type']);
            if ($data['log_contact_id'] != 0) {
                $list_actions[$i]['log_contact_id'] = $this->getContactname($data['log_contact_id']);
            } else {
                $list_actions[$i]['log_contact_id'] = 'System';
            }
            $i++;
        }
        $statement->closeCursor();
        unset($data);

        return $list_actions;
    }

    /**
     * returns list of host for this service
     *
     * @param $service_id
     *
     * @throws PDOException
     * @return array|int
     */
    public function getHostId($service_id): array|int
    {
        global $pearDBO;

        // Get Hosts
        $query = <<<'SQL'
            SELECT a.action_log_id,
                m.field_value
            FROM log_action a
            INNER JOIN log_action_modification m
                ON m.action_log_id = a.action_log_id
            WHERE object_id = :service_id
                AND object_type = 'service'
                AND (field_name = 'service_hPars' OR field_name = 'hostId')
                AND field_value <> ''
            ORDER BY action_log_date DESC
            LIMIT 1
            SQL;
        $statement = $pearDBO->prepare($query);
        $statement->bindValue(':service_id', $service_id, PDO::PARAM_INT);
        $statement->execute();
        $info = $statement->fetch(PDO::FETCH_ASSOC);
        if (isset($info['field_value']) && $info['field_value'] != '') {
            return ['h' => $info['field_value']];
        }

        // Get hostgroups
        $query = "SELECT a.action_log_id, field_value 
                    FROM log_action a, log_action_modification m 
                    WHERE m.action_log_id = a.action_log_id 
                    AND field_name LIKE 'service_hgPars' 
                    AND object_id = :service_id
                    AND object_type = 'service'
                    AND field_value <> '' 
                    ORDER BY action_log_date DESC 
                    LIMIT 1";
        $statement = $pearDBO->prepare($query);
        $statement->bindValue(':service_id', $service_id, PDO::PARAM_INT);
        $statement->execute();
        $info = $statement->fetch(PDO::FETCH_ASSOC);
        if (isset($info['field_value']) && $info['field_value'] != '') {
            return ['hg' => $info['field_value']];
        }

        return -1;
    }

    /**
     * @param $host_id
     *
     * @throws PDOException
     * @return mixed
     */
    public function getHostName($host_id): mixed
    {
        global $pearDB, $pearDBO;

        $statement = $pearDB->prepare("SELECT host_name FROM host WHERE host_register = '1' AND host_id = :host_id");
        $statement->bindValue(':host_id', $host_id, PDO::PARAM_INT);
        $statement->execute();
        $info = $statement->fetch(PDO::FETCH_ASSOC);
        if (isset($info['host_name'])) {
            return $info['host_name'];
        }

        $statement = $pearDBO->prepare(
            <<<'SQL'
                SELECT object_id,
                    object_name
                FROM log_action
                WHERE object_type = 'host'
                    AND object_id = :host_id
                SQL
        );
        $statement->bindValue(':host_id', $host_id, PDO::PARAM_INT);
        $statement->execute();
        $info = $statement->fetch(PDO::FETCH_ASSOC);
        if (isset($info['object_name'])) {
            return $info['object_name'];
        }

        $statement = $pearDBO->prepare('SELECT name FROM hosts WHERE host_id = :host_id');
        $statement->bindValue(':host_id', $host_id, PDO::PARAM_INT);
        $statement->execute();
        $info = $statement->fetch(PDO::FETCH_ASSOC);

        return $info['name'] ?? -1;
    }

    /**
     * @param $hg_id
     *
     * @throws PDOException
     * @return mixed
     */
    public function getHostGroupName($hg_id): mixed
    {
        global $pearDB, $pearDBO;

        $query = 'SELECT hg_name FROM hostgroup WHERE hg_id = :hg_id';
        $DBRESULT2 = $pearDB->prepare($query);
        $DBRESULT2->bindValue(':hg_id', $hg_id, PDO::PARAM_INT);
        $DBRESULT2->execute();
        $info = $DBRESULT2->fetch(PDO::FETCH_ASSOC);
        if (isset($info['hg_name'])) {
            return $info['hg_name'];
        }

        $query = "SELECT object_id, object_name FROM log_action WHERE object_type = 'service' AND object_id = :hg_id";
        $DBRESULT2 = $pearDBO->prepare($query);
        $DBRESULT2->bindValue(':hg_id', $hg_id, PDO::PARAM_INT);
        $DBRESULT2->execute();
        $info = $DBRESULT2->fetch(PDO::FETCH_ASSOC);

        return $info['object_name'] ?? -1;
    }

    /**
     * returns list of modifications
     *
     * @param int $id
     * @param string $objectType
     *
     * @throws PDOException
     * @return array
     */
    public function listModification(int $id, string $objectType): array
    {
        global $pearDBO;
        $list_modifications = [];
        $ref = [];
        $i = 0;

        $objectType = HtmlAnalyzer::sanitizeAndRemoveTags($objectType);

        $statement1 = $pearDBO->prepare('
            SELECT action_log_id, action_log_date, action_type FROM log_action
            WHERE object_id = :object_id
            AND object_type = :object_type ORDER BY action_log_date ASC
        ');
        $statement1->bindValue(':object_id', $id, PDO::PARAM_INT);
        $statement1->bindValue(':object_type', $objectType);
        $statement1->execute();
        while ($row = $statement1->fetch(PDO::FETCH_ASSOC)) {
            $DBRESULT2 = $pearDBO->prepare(
                'SELECT action_log_id,field_name,field_value
                FROM `log_action_modification`
                WHERE action_log_id = :action_log_id'
            );
            $DBRESULT2->bindValue(':action_log_id', $row['action_log_id'], PDO::PARAM_INT);
            $DBRESULT2->execute();
            $macroPasswordStatement = $pearDBO->prepare(
                "SELECT field_value
                    FROM `log_action_modification`
                    WHERE action_log_id = :action_log_id
                    AND field_name = 'refMacroPassword'"
            );
            $macroPasswordStatement->bindValue(':action_log_id', $row['action_log_id'], PDO::PARAM_INT);
            $macroPasswordStatement->execute();
            $macroPasswordRef = [];
            if ($result = $macroPasswordStatement->fetch(PDO::FETCH_ASSOC)) {
                $macroPasswordRef = explode(',', $result['field_value']);
            }
            $rowFieldNames = [];
            while ($field = $DBRESULT2->fetch(PDO::FETCH_ASSOC)) {
                $rowFieldNames[$field['field_name']] = true;
                switch ($field['field_name']) {
                    case 'macroValue':
                        /*
                         * explode the macroValue string to easily change any password to ****** on the "After" part
                         * of the changeLog
                         */
                        $macroValueArray = explode(',', $field['field_value']);
                        foreach ($macroPasswordRef as $macroIdPassword) {
                            if (! empty($macroValueArray[$macroIdPassword])) {
                                $macroValueArray[$macroIdPassword] = self::PASSWORD_AFTER;
                            }
                        }
                        $field['field_value'] = implode(',', $macroValueArray);
                        /*
                         * change any password to ****** on the "Before" part of the changeLog
                         * and don't change anything if the 'macroValue' string only contains commas
                         */
                        if (
                            isset($ref[$field['field_name']])
                            && ! empty(str_replace(',', '', $ref[$field['field_name']]))
                        ) {
                            foreach ($macroPasswordRef as $macroIdPassword) {
                                $macroValueArray[$macroIdPassword] = self::PASSWORD_BEFORE;
                            }
                            $ref[$field['field_name']] = implode(',', $macroValueArray);
                        }
                        break;
                    case 'contact_passwd':
                    case 'contact_passwd2':
                        $field['field_value'] = self::PASSWORD_AFTER;
                        if (isset($ref[$field['field_name']])) {
                            $ref[$field['field_name']] = self::PASSWORD_BEFORE;
                        }
                }
                if (! isset($ref[$field['field_name']]) && $field['field_value'] != '') {
                    $list_modifications[$i]['action_log_id'] = $field['action_log_id'];
                    $list_modifications[$i]['field_name'] = $field['field_name'];
                    $list_modifications[$i]['field_value_before'] = '';
                    $list_modifications[$i]['field_value_after'] = $field['field_value'];
                    foreach ($macroPasswordRef as $macroPasswordId) {
                        // handle the display modification for the fields macroOldValue_n while nothing was set before
                        if (str_contains($field['field_name'], 'macroOldValue_' . $macroPasswordId)) {
                            $list_modifications[$i]['field_value_after'] = self::PASSWORD_AFTER;
                        }
                    }
                } elseif (isset($ref[$field['field_name']]) && $ref[$field['field_name']] !== $field['field_value']) {
                    $list_modifications[$i]['action_log_id'] = $field['action_log_id'];
                    $list_modifications[$i]['field_name'] = $field['field_name'];
                    $list_modifications[$i]['field_value_before'] = $ref[$field['field_name']];
                    $list_modifications[$i]['field_value_after'] = $field['field_value'];
                    foreach ($macroPasswordRef as $macroPasswordId) {
                        // handle the display modification for the fields macroOldValue_n for "Before" and "After" value
                        if (str_contains($field['field_name'], 'macroOldValue_' . $macroPasswordId)) {
                            $list_modifications[$i]['field_value_before'] = self::PASSWORD_BEFORE;
                            $list_modifications[$i]['field_value_after'] = self::PASSWORD_AFTER;
                        }
                    }
                }
                $ref[$field['field_name']] = $field['field_value'];
                $i++;
            }
            if (isset($rowFieldNames['macroInput'])) {
                $i = $this->reconcileMacroKeys($ref, $rowFieldNames, $row['action_log_id'], $list_modifications, $i);
            } elseif ($row['action_type'] === ActionLog::ACTION_TYPE_CHANGE) {
                // A change that does not log the macros (the legacy form once they are all removed, a partial update)
                // may have changed them: their last values must not be shown as the "before" of a later line.
                $ref = array_filter(
                    $ref,
                    static fn (string $fieldName): bool => ! str_starts_with($fieldName, 'macro_'),
                    ARRAY_FILTER_USE_KEY,
                );
            }
        }

        return $list_modifications;
    }

    /**
     * Display clear action labels
     *
     * @param string $action
     *
     * @return mixed
     */
    public function replaceActiontype($action): mixed
    {
        $actionList = [];
        $actionList['d'] = 'Delete';
        $actionList['c'] = 'Change';
        $actionList['a'] = 'Create';
        $actionList['disable'] = 'Disable';
        $actionList['enable'] = 'Enable';
        $actionList['mc'] = 'Mass change';

        foreach ($actionList as $key => $value) {
            if ($action == $key) {
                $action = $value;
            }
        }

        return $action;
    }

    /**
     * @return array
     */
    public function listObjecttype(): array
    {
        return [
            0 => _('All'),
            1 => 'command',
            2 => 'timeperiod',
            3 => 'contact',
            4 => 'contactgroup',
            5 => 'host',
            6 => 'hostgroup',
            7 => 'service',
            8 => 'servicegroup',
            9 => 'traps',
            10 => 'escalation',
            11 => 'host dependency',
            12 => 'hostgroup dependency',
            13 => 'service dependency',
            14 => 'servicegroup dependency',
            15 => 'poller',
            16 => 'engine',
            17 => 'broker',
            18 => 'resources',
            19 => 'meta',
            20 => 'access group',
            21 => 'menu access',
            22 => 'resource access',
            23 => 'action access',
            24 => 'manufacturer',
            25 => 'hostcategories',
        ];
    }

    /**
     * @param array $ret
     *
     * @return array
     */
    public static function prepareChanges($ret): array
    {
        global $pearDB;

        $uselessKey = [];
        $uselessKey['submitA'] = 1;
        $uselessKey['o'] = 1;
        $uselessKey['initialValues'] = 1;
        $uselessKey['centreon_token'] = 1;

        if (! isset($ret)) {
            return [];
        }
        $info = [];
        $oldMacroPassword = [];
        foreach ($ret as $key => $value) {
            if (! isset($uselessKey[trim($key)])) {
                if (is_array($value)) {
                    /*
                     * Set a new refMacroPassword value to be able to find which macro index is a password
                     * in the listModification method and hash password in log_action_modification table
                     */
                    if ($key === 'macroValue' && isset($ret['macroPassword'])) {
                        foreach ($value as $macroId => $macroValue) {
                            if (array_key_exists($macroId, $ret['macroPassword'])) {
                                $info['refMacroPassword'] = implode(',', array_keys($ret['macroPassword']));
                                $value[$macroId] = md5($macroValue);
                                if (! empty($ret['macroOldValue_' . $macroId])) {
                                    $oldMacroPassword['macroOldValue_' . $macroId] = md5(
                                        $ret['macroOldValue_' . $macroId]
                                    );
                                }
                            }
                        }
                    }
                    $info[$key] = $value[$key] ?? implode(',', $value);
                } else {
                    $info[$key] = CentreonDB::escape($value);
                }
            }
        }

        foreach ($oldMacroPassword as $oldMacroPasswordName => $oldMacroPasswordValue) {
            $info[$oldMacroPasswordName] = $oldMacroPasswordValue;
        }

        return $info;
    }

    /**
     * The configuration API logs each macro value under its own `macro_<NAME>` key, the legacy form does not. On a
     * line that logs the macros (it has `macroInput`), the last value of a macro key the line lacks is forgotten, so
     * that it is never shown as the "before" of a later line:
     * - when the line has every macro of the object (it has a macro key, or no macro at all), that macro was
     *   removed: its removal is listed;
     * - otherwise it is a line of the legacy form, which may have changed the value: the next macro key is shown as
     *   new rather than with an outdated "before".
     *
     * @param array<string, string> $ref the last value of each field, the line's included
     * @param array<string, true> $rowFieldNames the fields of the line
     * @param int|string $actionLogId
     * @param array<int, array<string, mixed>> $listModifications
     * @param int $index the next index of $listModifications
     *
     * @return int the next index of $listModifications
     */
    private function reconcileMacroKeys(
        array &$ref,
        array $rowFieldNames,
        int|string $actionLogId,
        array &$listModifications,
        int $index,
    ): int {
        $hasEveryMacro = $ref['macroInput'] === ''
            || array_any(array_keys($rowFieldNames), static fn (string $name): bool => str_starts_with($name, 'macro_'));
        foreach (array_keys($ref) as $fieldName) {
            if (! str_starts_with($fieldName, 'macro_') || isset($rowFieldNames[$fieldName])) {
                continue;
            }
            if ($hasEveryMacro && $ref[$fieldName] !== '') {
                $listModifications[$index] = [
                    'action_log_id' => $actionLogId,
                    'field_name' => $fieldName,
                    'field_value_before' => $ref[$fieldName],
                    'field_value_after' => '',
                ];
                $index++;
            }
            unset($ref[$fieldName]);
        }

        return $index;
    }
}
