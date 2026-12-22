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

namespace App\ActivityLogging\Domain\Aggregate;

/**
 * The configuration page a logged target is edited on.
 */
enum ConfigurationPageEnum: string
{
    case Command = 'command';
    case TimePeriod = 'time_period';
    case Contact = 'contact';
    case ContactGroup = 'contact_group';
    case Host = 'host';
    case HostTemplate = 'host_template';
    case HostGroup = 'host_group';
    case Service = 'service';
    case ServiceByHostGroup = 'service_by_host_group';
    case ServiceTemplate = 'service_template';
    case ServiceGroup = 'service_group';
    case Trap = 'trap';
    case TrapGroup = 'trap_group';
    case Manufacturer = 'manufacturer';
    case Escalation = 'escalation';
    case HostDependency = 'host_dependency';
    case HostGroupDependency = 'host_group_dependency';
    case ServiceDependency = 'service_dependency';
    case ServiceGroupDependency = 'service_group_dependency';
    case MetaServiceDependency = 'meta_service_dependency';
    case MetaService = 'meta_service';
    case Poller = 'poller';
    case Engine = 'engine';
    case Broker = 'broker';
    case Resource = 'resource';
    case AccessGroup = 'access_group';
    case MenuAccess = 'menu_access';
    case ResourceAccess = 'resource_access';
    case ActionAccess = 'action_access';
    case HostCategory = 'host_category';
    case HostSeverity = 'host_severity';
    case ServiceCategory = 'service_category';
    case ServiceSeverity = 'service_severity';
    case AiProvider = 'ai_provider';
}
