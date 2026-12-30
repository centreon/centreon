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

namespace App\ActivityLogging\Domain\Service;

use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;

/**
 * Which logged fields hide their stored value.
 *
 * - The contact passwords are always hashes: every log recording them shows them as changed, masked.
 * - Macro values, credentials and secret-holding fields are masked whole on every log; a resource
 *   value from the first log that flags it as a password on (the legacy form cannot clear the flag).
 * - On a host or service log, a field name no host or service writer is known to log is a macro
 *   (CLAPI logs a macro under its own name, a duplicate under "_<NAME>_"): masked whole. A macro
 *   named exactly like a known field cannot be told apart and is returned as stored.
 * - A macro value the configuration API logs, under "macro_<NAME>" in a log that lists NAME under
 *   "macroInput", is returned as stored: that API logs a password value as a placeholder. CLAPI never
 *   logs the macro names, so a CLAPI macro named "macro_<NAME>" stays masked.
 *
 * Every other field is returned as stored.
 */
final readonly class MaskedFieldPolicy
{
    public const MASKED_BEFORE = '*******';
    public const MASKED_AFTER = '******';
    public const MACRO_NAMES_FIELD = 'macroInput';
    private const CONTACT_PASSWORD_FIELDS = ['contact_passwd', 'contact_passwd2'];
    private const ALWAYS_MASKED_FIELDS = [
        'macroValue',
        'contact_autologin_key',
        'current_password',
        'host_snmp_community',
        'snmpCommunity',
    ];
    private const ALWAYS_MASKED_FIELD_PATTERN = '/\AmacroOldValue_\d+\z/';
    private const PASSWORD_FLAGGED_FIELD = 'resource_line';
    private const PASSWORD_FLAG_FIELD = 'is_password';
    private const PASSWORD_FLAG_SET = '1';
    private const HOST_AND_SERVICE_TYPES = [TargetTypeEnum::Host, TargetTypeEnum::HostTemplate, TargetTypeEnum::Service];
    private const API_MACRO_FIELD_PREFIX = 'macro_';

    // every field name a host or service writer logs; the masked ones above are left out on purpose
    private const HOST_AND_SERVICE_FIELDS = [
        'acknowledgementTimeout',
        'acl_groups',
        'actionUrl',
        'Active checks enabled',
        'activeCheckEnabled',
        'activeChecks',
        'add_new',
        'addInheritedContact',
        'addInheritedContactGroup',
        'address',
        'alias',
        'argChecker',
        'cg_additive_inheritance',
        'change',
        'Check freshness',
        'checkCommandArgs',
        'checkCommandId',
        'checkFreshness',
        'checkTimePeriodId',
        'checkTimeperiodId',
        'child',
        'className',
        'command_command_id',
        'command_command_id2',
        'command_command_id_arg',
        'command_command_id_arg1',
        'command_command_id_arg2',
        'commandArguments',
        'commandId',
        'comment',
        'contact',
        'contact_additive_inheritance',
        'contactAdditiveInheritance',
        'contactgroup',
        'contactGroupAdditiveInheritance',
        'Create services linked to templates',
        'criticality_id',
        'display_name',
        'dupSvTplAssoc',
        'ehi_2d_coords',
        'ehi_3d_coords',
        'ehi_action_url',
        'ehi_icon_image',
        'ehi_icon_image_alt',
        'ehi_id',
        'ehi_notes',
        'ehi_notes_url',
        'ehi_statusmap_image',
        'ehi_vrml_image',
        'esi_action_url',
        'esi_icon_image',
        'esi_icon_image_alt',
        'esi_id',
        'esi_notes',
        'esi_notes_url',
        'Event handler enabled',
        'eventHandlerArguments',
        'eventHandlerCommandArgs',
        'eventHandlerCommandId',
        'eventHandlerEnabled',
        'eventHandlerId',
        'example1',
        'example2',
        'firstNotificationDelay',
        'Flap detection enabled',
        'flap_detection_options',
        'flapDetectionEnabled',
        'freshnessChecked',
        'freshnessThreshold',
        'geo_coords',
        'geoCoordinates',
        'geoCoords',
        'graph_id',
        'graphTemplateId',
        'highFlapThreshold',
        'Host alias',
        'Host IP address',
        'Host name',
        'host_acknowledgement_timeout',
        'host_activate',
        'host_active_checks_enabled',
        'host_address',
        'host_alias',
        'host_cgs',
        'host_check_freshness',
        'host_check_interval',
        'host_checks_enabled',
        'host_childs',
        'host_comment',
        'host_cs',
        'host_event_handler_enabled',
        'host_first_notification_delay',
        'host_flap_detection_enabled',
        'host_freshness_threshold',
        'host_hcs',
        'host_hgs',
        'host_high_flap_threshold',
        'host_host_id',
        'host_id',
        'host_location',
        'host_locked',
        'host_low_flap_threshold',
        'host_max_check_attempts',
        'host_name',
        'host_notification_interval',
        'host_notification_options',
        'host_notifications_enabled',
        'host_notifOpts',
        'host_obsess_over_host',
        'host_parallel_template',
        'host_parents',
        'host_passive_checks_enabled',
        'host_process_perf_data',
        'host_recovery_notification_delay',
        'host_register',
        'host_resolve',
        'host_retain_nonstatus_information',
        'host_retain_status_information',
        'host_retry_check_interval',
        'host_snmp_version',
        'host_stalking_options',
        'host_stalOpts',
        'host_svTpls',
        'host_template_model_htm_id',
        'hostcategory',
        'hostgroup',
        'hostId',
        'hostTemplateIds',
        'iconAlternative',
        'iconAlternativeText',
        'iconId',
        'id',
        'initial_state',
        'Is activated',
        'isActivated',
        'isContactAdditiveInheritance',
        'isContactGroupAdditiveInheritance',
        'isLocked',
        'lowFlapThreshold',
        'macChecker',
        'Macro names',
        'macroDelete',
        'macroFrom',
        'macroId',
        'macroInput',
        'macroName',
        'macroPassword',
        'maxCheckAttempts',
        'mc_cg_additive_inheritance',
        'mc_contact_additive_inheritance',
        'mc_mod_cgs',
        'mc_mod_hcg',
        'mc_mod_hch',
        'mc_mod_hhc',
        'mc_mod_hhg',
        'mc_mod_hpar',
        'mc_mod_htpl',
        'mc_mod_notifopt_first_notification_delay',
        'mc_mod_notifopt_notification_interval',
        'mc_mod_notifopt_timeperiod',
        'mc_mod_notifopts',
        'mc_mod_nsid',
        'mc_mod_Pars',
        'mc_mod_sc',
        'mc_mod_sgs',
        'mc_mod_tplp',
        'mc_mod_traps',
        'Monitoring server name',
        'monitoringServerId',
        'nagios_server_id',
        'name',
        'normalCheckInterval',
        'note',
        'noteUrl',
        'notificationEnabled',
        'notificationInterval',
        'notificationOptions',
        'Notifications enabled',
        'notificationsEnabled',
        'notificationTimePeriodId',
        'notificationTimeperiodId',
        'notificationTypes',
        'Obsess over host',
        'p',
        'parent',
        'Passive checks enabled',
        'passiveCheck',
        'passiveCheckEnabled',
        'recoveryNotificationDelay',
        'refMacroPassword',
        'Retain nonstatus information',
        'Retain status information',
        'retryCheckInterval',
        'select',
        'service_acknowledgement_timeout',
        'service_activate',
        'service_active_checks_enabled',
        'service_alias',
        'service_categories',
        'service_cgs',
        'service_check_freshness',
        'service_comment',
        'service_cs',
        'service_description',
        'service_event_handler_enabled',
        'service_first_notification_delay',
        'service_flap_detection_enabled',
        'service_freshness_threshold',
        'service_hgPars',
        'service_high_flap_threshold',
        'service_hPars',
        'service_id',
        'service_inherit_contacts_from_host',
        'service_is_volatile',
        'service_locked',
        'service_low_flap_threshold',
        'service_max_check_attempts',
        'service_name',
        'service_normal_check_interval',
        'service_notification_interval',
        'service_notification_options',
        'service_notifications_enabled',
        'service_notifOpts',
        'service_obsess_over_service',
        'service_parallelize_check',
        'service_passive_checks_enabled',
        'service_process_perf_data',
        'service_recovery_notification_delay',
        'service_register',
        'service_retain_nonstatus_information',
        'service_retain_status_information',
        'service_retry_check_interval',
        'service_service_id',
        'service_sgs',
        'service_stalking_options',
        'service_stalOpts',
        'service_template_model_stm_id',
        'service_traps',
        'service_use_only_contacts_from_host',
        'serviceTemplateParentId',
        'severity_id',
        'severityId',
        'shortName',
        'snmpVersion',
        'submitC',
        'submitMC',
        'template',
        'templates',
        'Templates selected',
        'timeperiod_tp_id',
        'timeperiod_tp_id2',
        'timezoneId',
        'tpSelect',
        'volatility',
    ];

    // rows of the legacy form macro and template lists, posted as "<name>_<index>"
    private const HOST_AND_SERVICE_INDEXED_FIELD_PATTERN = '/\A(?:macroDescription|macroOriginalName|macroTpl|macroTplValToDisplay|isFrozen|clone_order_macro|clone_order_template|macroInput)_\d+\z/';

    public function isContactPassword(string $field): bool
    {
        return in_array($field, self::CONTACT_PASSWORD_FIELDS, true);
    }

    /**
     * @param bool $resourceIsPassword whether an earlier log of the target marked its resource as a password
     */
    public function isMaskedWhole(string $field, ActivityLog $log, bool $resourceIsPassword): bool
    {
        if (in_array($field, self::ALWAYS_MASKED_FIELDS, true) || preg_match(self::ALWAYS_MASKED_FIELD_PATTERN, $field) === 1) {
            return true;
        }

        if ($field === self::PASSWORD_FLAGGED_FIELD) {
            return $resourceIsPassword || $this->marksResourceAsPassword($log);
        }

        if (! in_array($log->target->type, self::HOST_AND_SERVICE_TYPES, true)) {
            return false;
        }

        return ! in_array($field, self::HOST_AND_SERVICE_FIELDS, true)
            && preg_match(self::HOST_AND_SERVICE_INDEXED_FIELD_PATTERN, $field) !== 1
            && ! $this->isApiMacroField($field, $log);
    }

    /**
     * Whether the field is a macro value of the configuration API: "macro_<NAME>", NAME listed in the log's macro names.
     */
    public function isApiMacroField(string $field, ActivityLog $log): bool
    {
        $macroName = mb_substr($field, mb_strlen(self::API_MACRO_FIELD_PREFIX));
        if (! $this->isApiMacroFieldName($field) || $macroName === '' || ! $this->listsMacroNames($log)) {
            return false;
        }

        return in_array($macroName, explode(',', $log->details[self::MACRO_NAMES_FIELD]), true);
    }

    /**
     * Whether the log lists the macro names, as the legacy form and the configuration API do.
     */
    public function listsMacroNames(ActivityLog $log): bool
    {
        return array_key_exists(self::MACRO_NAMES_FIELD, $log->details);
    }

    /**
     * Takes an array key as is: PHP turns a numeric field name into an integer.
     */
    public function isApiMacroFieldName(int|string $field): bool
    {
        return str_starts_with((string) $field, self::API_MACRO_FIELD_PREFIX);
    }

    public function marksResourceAsPassword(ActivityLog $log): bool
    {
        return ($log->details[self::PASSWORD_FLAG_FIELD] ?? null) === self::PASSWORD_FLAG_SET;
    }
}
