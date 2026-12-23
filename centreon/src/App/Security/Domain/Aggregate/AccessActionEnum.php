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

namespace App\Security\Domain\Aggregate;

/**
 * An action users can be allowed to do, under the name it is stored with.
 */
enum AccessActionEnum: string
{
    case TopCounter = 'top_counter';
    case PollerStats = 'poller_stats';
    case PollerListing = 'poller_listing';
    case CreateEditPollerCfg = 'create_edit_poller_cfg';
    case DeletePollerCfg = 'delete_poller_cfg';
    case GenerateCfg = 'generate_cfg';
    case GenerateTrap = 'generate_trap';
    case SeeCheckCommands = 'see_check_commands';
    case ManageCheckCommands = 'manage_check_commands';
    case SeeNotificationCommands = 'see_notification_commands';
    case ManageNotificationCommands = 'manage_notification_commands';
    case SeeDiscoveryCommands = 'see_discovery_commands';
    case ManageDiscoveryCommands = 'manage_discovery_commands';
    case SeeMiscellaneousCommands = 'see_miscellaneous_commands';
    case ManageMiscellaneousCommands = 'manage_miscellaneous_commands';
    case ServiceChecks = 'service_checks';
    case ServiceNotifications = 'service_notifications';
    case ServiceAcknowledgement = 'service_acknowledgement';
    case ServiceDisacknowledgement = 'service_disacknowledgement';
    case ServiceScheduleCheck = 'service_schedule_check';
    case ServiceScheduleForcedCheck = 'service_schedule_forced_check';
    case ServiceScheduleDowntime = 'service_schedule_downtime';
    case ServiceComment = 'service_comment';
    case ServiceEventHandler = 'service_event_handler';
    case ServiceFlapDetection = 'service_flap_detection';
    case ServicePassiveChecks = 'service_passive_checks';
    case ServiceSubmitResult = 'service_submit_result';
    case ServiceDisplayCommand = 'service_display_command';
    case HostChecks = 'host_checks';
    case HostNotifications = 'host_notifications';
    case HostAcknowledgement = 'host_acknowledgement';
    case HostDisacknowledgement = 'host_disacknowledgement';
    case HostScheduleCheck = 'host_schedule_check';
    case HostScheduleForcedCheck = 'host_schedule_forced_check';
    case HostScheduleDowntime = 'host_schedule_downtime';
    case HostComment = 'host_comment';
    case HostEventHandler = 'host_event_handler';
    case HostFlapDetection = 'host_flap_detection';
    case HostChecksForServices = 'host_checks_for_services';
    case HostNotificationsForServices = 'host_notifications_for_services';
    case HostSubmitResult = 'host_submit_result';
    case GlobalShutdown = 'global_shutdown';
    case GlobalRestart = 'global_restart';
    case GlobalNotifications = 'global_notifications';
    case GlobalServiceChecks = 'global_service_checks';
    case GlobalServicePassiveChecks = 'global_service_passive_checks';
    case GlobalHostChecks = 'global_host_checks';
    case GlobalHostPassiveChecks = 'global_host_passive_checks';
    case GlobalEventHandler = 'global_event_handler';
    case GlobalFlapDetection = 'global_flap_detection';
    case GlobalServiceObsess = 'global_service_obsess';
    case GlobalHostObsess = 'global_host_obsess';
    case GlobalPerfData = 'global_perf_data';
    case ManageTokens = 'manage_tokens';

    public function category(): AccessActionCategoryEnum
    {
        return match ($this) {
            self::TopCounter,
            self::PollerStats,
            self::PollerListing => AccessActionCategoryEnum::Global,
            self::CreateEditPollerCfg,
            self::DeletePollerCfg,
            self::GenerateCfg,
            self::GenerateTrap => AccessActionCategoryEnum::Poller,
            self::SeeCheckCommands,
            self::ManageCheckCommands,
            self::SeeNotificationCommands,
            self::ManageNotificationCommands,
            self::SeeDiscoveryCommands,
            self::ManageDiscoveryCommands,
            self::SeeMiscellaneousCommands,
            self::ManageMiscellaneousCommands => AccessActionCategoryEnum::Command,
            self::ServiceChecks,
            self::ServiceNotifications,
            self::ServiceAcknowledgement,
            self::ServiceDisacknowledgement,
            self::ServiceScheduleCheck,
            self::ServiceScheduleForcedCheck,
            self::ServiceScheduleDowntime,
            self::ServiceComment,
            self::ServiceEventHandler,
            self::ServiceFlapDetection,
            self::ServicePassiveChecks,
            self::ServiceSubmitResult,
            self::ServiceDisplayCommand => AccessActionCategoryEnum::Service,
            self::HostChecks,
            self::HostNotifications,
            self::HostAcknowledgement,
            self::HostDisacknowledgement,
            self::HostScheduleCheck,
            self::HostScheduleForcedCheck,
            self::HostScheduleDowntime,
            self::HostComment,
            self::HostEventHandler,
            self::HostFlapDetection,
            self::HostChecksForServices,
            self::HostNotificationsForServices,
            self::HostSubmitResult => AccessActionCategoryEnum::Host,
            self::GlobalShutdown,
            self::GlobalRestart,
            self::GlobalNotifications,
            self::GlobalServiceChecks,
            self::GlobalServicePassiveChecks,
            self::GlobalHostChecks,
            self::GlobalHostPassiveChecks,
            self::GlobalEventHandler,
            self::GlobalFlapDetection,
            self::GlobalServiceObsess,
            self::GlobalHostObsess,
            self::GlobalPerfData => AccessActionCategoryEnum::Engine,
            self::ManageTokens => AccessActionCategoryEnum::Administration,
        };
    }

    /**
     * Whether the action can be done from a central server only, not from a remote one.
     */
    public function isCentralOnly(): bool
    {
        return in_array($this, [
            self::ServiceChecks,
            self::ServiceNotifications,
            self::ServiceEventHandler,
            self::ServiceFlapDetection,
            self::ServicePassiveChecks,
            self::HostChecks,
            self::HostNotifications,
            self::HostEventHandler,
            self::HostFlapDetection,
            self::HostChecksForServices,
            self::HostNotificationsForServices,
        ], true);
    }
}
