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

namespace App\Security\Infrastructure\Dbal;

use App\ActivityLogging\Domain\Security\ActivityLogPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\AgentConfigurationPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\CommandPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ConnectorPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ContactGroupPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\GlobalMacroPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\HostCategoryPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\HostGroupPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\HostPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\HostSeverityPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\HostTemplatePermissionEnum;
use App\MonitoringConfiguration\Domain\Security\NotificationContactPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\PollerPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ResourceAccessRulePermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ServiceCategoryPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ServiceGroupPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ServicePermissionEnum;
use App\MonitoringConfiguration\Domain\Security\TimePeriodPermissionEnum;
use App\PlatformStatus\Domain\Security\BrokerStatisticsPermissionEnum;
use App\PlatformStatus\Domain\Security\DatabasesPermissionEnum;
use App\PlatformStatus\Domain\Security\EngineStatisticsPermissionEnum;
use App\PlatformStatus\Domain\Security\PollerPerformancePermissionEnum;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-import-type RowTypeAlias from DbalCredentialRepository
 *
 * @implements TransformerInterface<RowTypeAlias, Credential>
 */
final readonly class CredentialTransformer implements TransformerInterface
{
    private const POLLER_PERFORMANCE_PERMISSIONS = [
        PollerPerformancePermissionEnum::CanRead->value,
        BrokerStatisticsPermissionEnum::CanRead->value,
        EngineStatisticsPermissionEnum::CanRead->value,
    ];

    /**
     * A legacy topology role maps to one new permission, or — when a single legacy role governs
     * several distinct new concepts — to a list of them.
     *
     * @var array<string, string|list<string>>
     */
    private const LEGACY_PERMISSION_MAP = [
        'ROLE_CONFIGURATION_SERVICES_CATEGORIES_R' => ServiceCategoryPermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_SERVICES_CATEGORIES_RW' => ServiceCategoryPermissionEnum::CanWrite->value,
        'ROLE_CONFIGURATION_SERVICES_SERVICES_BY_HOST_R' => ServicePermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_SERVICES_SERVICES_BY_HOST_RW' => ServicePermissionEnum::CanReadAndWrite->value,
        'ROLE_CONFIGURATION_SERVICES_SERVICE_GROUPS_R' => ServiceGroupPermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_SERVICES_SERVICE_GROUPS_RW' => ServiceGroupPermissionEnum::CanReadAndWrite->value,
        'ROLE_ADMINISTRATION_ACL_RESOURCE_ACCESS_MANAGEMENT_RW' => ResourceAccessRulePermissionEnum::CanReadAndWrite->value,
        'ROLE_CONFIGURATION_POLLERS_GLOBAL_MACROS_RW' => GlobalMacroPermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_COMMANDS_CONNECTORS_R' => ConnectorPermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_COMMANDS_CONNECTORS_RW' => ConnectorPermissionEnum::CanReadAndWrite->value,
        'ROLE_CONFIGURATION_POLLERS_AGENT_CONFIGURATIONS_RW' => AgentConfigurationPermissionEnum::CanReadAndWrite->value,
        'ROLE_CONFIGURATION_POLLERS_POLLERS_R' => PollerPermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_POLLERS_POLLERS_RW' => PollerPermissionEnum::CanReadAndWrite->value,
        'ROLE_CONFIGURATION_HOSTS_HOST_GROUPS_R' => HostGroupPermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_HOSTS_HOST_GROUPS_RW' => HostGroupPermissionEnum::CanReadAndWrite->value,
        'ROLE_CONFIGURATION_HOSTS_HOSTS_R' => HostPermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_HOSTS_HOSTS_RW' => HostPermissionEnum::CanReadAndWrite->value,
        'ROLE_CONFIGURATION_HOSTS_TEMPLATES_R' => HostTemplatePermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_HOSTS_TEMPLATES_RW' => HostTemplatePermissionEnum::CanReadAndWrite->value,
        // host categories and host severities are stored in the same `hostcategories` table and
        // legacy gates both listings on this single topology role, so it grants both new permissions.
        'ROLE_CONFIGURATION_HOSTS_CATEGORIES_R' => [
            HostCategoryPermissionEnum::CanRead->value,
            HostSeverityPermissionEnum::CanRead->value,
        ],
        'ROLE_CONFIGURATION_HOSTS_CATEGORIES_RW' => [
            HostCategoryPermissionEnum::CanReadAndWrite->value,
            HostSeverityPermissionEnum::CanReadAndWrite->value,
        ],
        'ROLE_CONFIGURATION_USERS_CONTACT_GROUPS_R' => ContactGroupPermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_USERS_CONTACT_GROUPS_RW' => ContactGroupPermissionEnum::CanReadAndWrite->value,
        'ROLE_CONFIGURATION_USERS_CONTACTS__USERS_R' => NotificationContactPermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_USERS_CONTACTS__USERS_RW' => NotificationContactPermissionEnum::CanReadAndWrite->value,
        'ROLE_CONFIGURATION_USERS_TIME_PERIODS_R' => TimePeriodPermissionEnum::CanRead->value,
        'ROLE_CONFIGURATION_USERS_TIME_PERIODS_RW' => TimePeriodPermissionEnum::CanReadAndWrite->value,
        'ROLE_ADMINISTRATION_PLATFORM_STATUS_BROKER_STATISTICS_R' => BrokerStatisticsPermissionEnum::CanRead->value,
        'ROLE_ADMINISTRATION_PLATFORM_STATUS_BROKER_STATISTICS_RW' => BrokerStatisticsPermissionEnum::CanRead->value,
        'ROLE_ADMINISTRATION_PLATFORM_STATUS_ENGINE_STATISTICS_R' => EngineStatisticsPermissionEnum::CanRead->value,
        'ROLE_ADMINISTRATION_PLATFORM_STATUS_ENGINE_STATISTICS_RW' => EngineStatisticsPermissionEnum::CanRead->value,
        // the page shows the statistics of the brokers and of the engine too
        'ROLE_ADMINISTRATION_PLATFORM_STATUS_POLLER_PERFORMANCE_R' => self::POLLER_PERFORMANCE_PERMISSIONS,
        'ROLE_ADMINISTRATION_PLATFORM_STATUS_POLLER_PERFORMANCE_RW' => self::POLLER_PERFORMANCE_PERMISSIONS,
        'ROLE_ADMINISTRATION_PLATFORM_STATUS_DATABASES_R' => DatabasesPermissionEnum::CanRead->value,
        'ROLE_ADMINISTRATION_PLATFORM_STATUS_DATABASES_RW' => DatabasesPermissionEnum::CanRead->value,
        'ROLE_ADMINISTRATION_LOGS_R' => ActivityLogPermissionEnum::CanRead->value,
        'ROLE_ADMINISTRATION_LOGS_RW' => ActivityLogPermissionEnum::CanRead->value,
    ];

    /**
     * @var array<string, string>
     */
    private const LEGACY_ROLE_MAP = [
        // pollers
        'create_edit_poller_cfg' => PollerPermissionEnum::CanCreateEdit->value,
        // commands
        'see_check_commands' => CommandPermissionEnum::CanReadChecks->value,
        'manage_check_commands' => CommandPermissionEnum::CanReadAndWriteChecks->value,
        'see_notification_commands' => CommandPermissionEnum::CanReadNotifications->value,
        'manage_notification_commands' => CommandPermissionEnum::CanReadAndWriteNotifications->value,
        'see_discovery_commands' => CommandPermissionEnum::CanReadDiscovery->value,
        'manage_discovery_commands' => CommandPermissionEnum::CanReadAndWriteDiscovery->value,
        'see_miscellaneous_commands' => CommandPermissionEnum::CanReadMiscellaneous->value,
        'manage_miscellaneous_commands' => CommandPermissionEnum::CanReadAndWriteMiscellaneous->value,
    ];

    /**
     * @param RowTypeAlias $from
     */
    public function transform(mixed $from): Credential
    {
        $credential = new Credential(
            identifier: new CredentialIdentifier($from['c_alias']),
            userId: new UserId($from['c_id']),
            active: $from['c_active'] === '1',
        );
        foreach ($from['topology_permissions'] as $topology) {
            foreach ($this->mapTopologyToPermissions($topology) as $permission) {
                $credential->grantPermission($permission);
            }
        }

        if ($from['c_admin'] === '1') {
            $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));
        }

        if ($from['is_cloud_admin']) {
            $credential->assignRole(new Role('ROLE_CLOUD_ADMIN'));
        }

        foreach ($from['action_rules'] as $actionRule) {
            foreach ($this->mapActionRuleToRoles($actionRule) as $role) {
                $credential->assignRole($role);
            }

            if (in_array($actionRule, array_keys(self::LEGACY_ROLE_MAP), true)) {
                $credential->grantPermission(new Permission(self::LEGACY_ROLE_MAP[$actionRule]));
            }
        }

        return $credential;
    }

    /**
     * @return list<Permission>
     */
    private function mapTopologyToPermissions(string $topology): array
    {
        if (! $permissionStrings = (self::LEGACY_PERMISSION_MAP[$topology] ?? null)) {
            @trigger_error(\sprintf('"%s" topology role is not mapped to any "%s", add it to "%s::LEGACY_PERMISSION_MAP".', $topology, Permission::class, self::class), \E_USER_DEPRECATED);

            return [];
        }

        return array_map(
            static fn (string $permissionString): Permission => new Permission($permissionString),
            (array) $permissionStrings
        );
    }

    /**
     * @return array<Role>
     */
    private function mapActionRuleToRoles(string $actionRule): array
    {
        $legacyRoles = match ($actionRule) {
            'host_schedule_check' => ['ROLE_HOST_CHECK'],
            'host_schedule_forced_check' => ['ROLE_HOST_CHECK', 'ROLE_HOST_FORCED_CHECK'],
            'service_schedule_check' => ['ROLE_SERVICE_CHECK'],
            'service_schedule_forced_check' => ['ROLE_SERVICE_CHECK', 'ROLE_SERVICE_FORCED_CHECK'],
            'host_acknowledgement' => ['ROLE_HOST_ACKNOWLEDGEMENT'],
            'host_disacknowledgement' => ['ROLE_HOST_DISACKNOWLEDGEMENT'],
            'service_acknowledgement' => ['ROLE_SERVICE_ACKNOWLEDGEMENT'],
            'service_disacknowledgement' => ['ROLE_SERVICE_DISACKNOWLEDGEMENT'],
            'service_schedule_downtime' => ['ROLE_ADD_SERVICE_DOWNTIME', 'ROLE_CANCEL_SERVICE_DOWNTIME'],
            'host_schedule_downtime' => ['ROLE_ADD_HOST_DOWNTIME', 'ROLE_CANCEL_HOST_DOWNTIME'],
            'service_submit_result' => ['ROLE_SERVICE_SUBMIT_RESULT'],
            'host_submit_result' => ['ROLE_HOST_SUBMIT_RESULT'],
            'host_comment' => ['ROLE_HOST_ADD_COMMENT'],
            'service_comment' => ['ROLE_SERVICE_ADD_COMMENT'],
            'service_display_command' => ['ROLE_DISPLAY_COMMAND'],
            'generate_cfg' => ['ROLE_GENERATE_CONFIGURATION'],
            'manage_tokens' => ['ROLE_MANAGE_TOKENS', 'ROLE_CREATE_EDIT_POLLER_CFG'],
            'create_edit_poller_cfg' => ['ROLE_CREATE_EDIT_POLLER_CFG'],
            'delete_poller_cfg' => ['ROLE_DELETE_POLLER_CFG'],
            'top_counter' => ['ROLE_DISPLAY_TOP_COUNTER'],
            'poller_stats' => ['ROLE_DISPLAY_TOP_COUNTER_POLLERS_STATISTICS'],
            'see_check_commands' => ['ROLE_SEE_CHECK_COMMANDS'],
            'manage_check_commands' => ['ROLE_MANAGE_CHECK_COMMANDS'],
            'see_notification_commands' => ['ROLE_SEE_NOTIFICATION_COMMANDS'],
            'manage_notification_commands' => ['ROLE_MANAGE_NOTIFICATION_COMMANDS'],
            'see_discovery_commands' => ['ROLE_SEE_DISCOVERY_COMMANDS'],
            'manage_discovery_commands' => ['ROLE_MANAGE_DISCOVERY_COMMANDS'],
            'see_miscellaneous_commands' => ['ROLE_SEE_MISCELLANEOUS_COMMANDS'],
            'manage_miscellaneous_commands' => ['ROLE_MANAGE_MISCELLANEOUS_COMMANDS'],
            default => [],
        };

        $roles = [];
        foreach ($legacyRoles as $legacyRole) {
            if (! $roleString = (self::LEGACY_ROLE_MAP[$legacyRole] ?? null)) {
                @trigger_error(\sprintf('"%s" role is not mapped to any "%s", add it to "%s::LEGACY_ROLE_MAP".', $actionRule, Role::class, self::class), \E_USER_DEPRECATED);

                continue;
            }

            $roles[] = new Role($roleString);
        }

        return $roles;
    }
}
