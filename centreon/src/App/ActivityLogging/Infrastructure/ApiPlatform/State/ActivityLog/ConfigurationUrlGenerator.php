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

namespace App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use App\ActivityLogging\Domain\Aggregate\ConfigurationPageEnum;
use App\ActivityLogging\Domain\Aggregate\TargetId;

/**
 * The edit URL of a configuration page, relative to the Centreon web root: the caller adds the root it is
 * served under. Legacy pages open their form with "o=c", React pages with "mode=edit".
 */
final readonly class ConfigurationUrlGenerator
{
    public function generate(ConfigurationPageEnum $page, TargetId $id): string
    {
        return match ($page) {
            ConfigurationPageEnum::Command => $this->reactPage('/configuration/commands', $id),
            ConfigurationPageEnum::HostGroup => $this->reactPage('/configuration/hosts/groups', $id),
            ConfigurationPageEnum::AiProvider => $this->reactPage('/administration/parameters/ai-providers', $id),
            ConfigurationPageEnum::TimePeriod => $this->legacyPage(60304, 'tp_id', $id),
            ConfigurationPageEnum::Contact => $this->legacyPage(60301, 'contact_id', $id),
            ConfigurationPageEnum::ContactGroup => $this->legacyPage(60302, 'cg_id', $id),
            ConfigurationPageEnum::Host => $this->legacyPage(60101, 'host_id', $id),
            ConfigurationPageEnum::HostTemplate => $this->legacyPage(60103, 'host_id', $id),
            ConfigurationPageEnum::Service => $this->legacyPage(60201, 'service_id', $id),
            ConfigurationPageEnum::ServiceByHostGroup => $this->legacyPage(60202, 'service_id', $id),
            ConfigurationPageEnum::ServiceTemplate => $this->legacyPage(60206, 'service_id', $id),
            ConfigurationPageEnum::ServiceGroup => $this->legacyPage(60203, 'sg_id', $id),
            ConfigurationPageEnum::Trap => $this->legacyPage(61701, 'traps_id', $id),
            ConfigurationPageEnum::TrapGroup => $this->legacyPage(61705, 'id', $id),
            ConfigurationPageEnum::Manufacturer => $this->legacyPage(61702, 'id', $id),
            ConfigurationPageEnum::Escalation => $this->legacyPage(60401, 'esc_id', $id),
            ConfigurationPageEnum::HostDependency => $this->legacyPage(60407, 'dep_id', $id),
            ConfigurationPageEnum::HostGroupDependency => $this->legacyPage(60408, 'dep_id', $id),
            ConfigurationPageEnum::ServiceDependency => $this->legacyPage(60409, 'dep_id', $id),
            ConfigurationPageEnum::ServiceGroupDependency => $this->legacyPage(60410, 'dep_id', $id),
            ConfigurationPageEnum::MetaServiceDependency => $this->legacyPage(60411, 'dep_id', $id),
            ConfigurationPageEnum::MetaService => $this->legacyPage(60204, 'meta_id', $id),
            ConfigurationPageEnum::Poller => $this->legacyPage(60901, 'server_id', $id),
            ConfigurationPageEnum::Engine => $this->legacyPage(60903, 'nagios_id', $id),
            ConfigurationPageEnum::Broker => $this->legacyPage(60909, 'id', $id),
            ConfigurationPageEnum::Resource => $this->legacyPage(60904, 'resource_id', $id),
            ConfigurationPageEnum::AccessGroup => $this->legacyPage(50203, 'acl_group_id', $id),
            ConfigurationPageEnum::MenuAccess => $this->legacyPage(50201, 'acl_topo_id', $id),
            ConfigurationPageEnum::ResourceAccess => $this->legacyPage(50202, 'acl_res_id', $id),
            ConfigurationPageEnum::ActionAccess => $this->legacyPage(50204, 'acl_action_id', $id),
            ConfigurationPageEnum::HostCategory, ConfigurationPageEnum::HostSeverity => $this->legacyPage(60104, 'hc_id', $id),
            ConfigurationPageEnum::ServiceCategory, ConfigurationPageEnum::ServiceSeverity => $this->legacyPage(60209, 'sc_id', $id),
        };
    }

    private function legacyPage(int $page, string $idParameter, TargetId $id): string
    {
        return "/main.php?p={$page}&o=c&{$idParameter}={$id->value}";
    }

    private function reactPage(string $route, TargetId $id): string
    {
        return "{$route}?mode=edit&id={$id->value}";
    }
}
