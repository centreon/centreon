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
enum ConfigurationPageEnum
{
    case Command;
    case TimePeriod;
    case Contact;
    case ContactGroup;
    case Host;
    case HostTemplate;
    case HostGroup;
    case Service;
    case ServiceByHostGroup;
    case ServiceTemplate;
    case ServiceGroup;
    case Trap;
    case TrapGroup;
    case Manufacturer;
    case Escalation;
    case HostDependency;
    case HostGroupDependency;
    case ServiceDependency;
    case ServiceGroupDependency;
    case MetaServiceDependency;
    case MetaService;
    case Poller;
    case Engine;
    case Broker;
    case Resource;
    case AccessGroup;
    case MenuAccess;
    case ResourceAccess;
    case ActionAccess;
    case HostCategory;
    case HostSeverity;
    case ServiceCategory;
    case ServiceSeverity;
}
