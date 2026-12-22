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

namespace Tests\App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use App\ActivityLogging\Domain\Aggregate\ConfigurationPageEnum;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ConfigurationUrlGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigurationUrlGeneratorTest extends TestCase
{
    #[DataProvider('providePages')]
    public function testItBuildsTheUrlOfEachPage(ConfigurationPageEnum $page, string $expected): void
    {
        self::assertSame($expected, (new ConfigurationUrlGenerator())->generate($page, new TargetId(42)));
    }

    /**
     * @return iterable<string, array{ConfigurationPageEnum, string}>
     */
    public static function providePages(): iterable
    {
        yield 'Command' => [ConfigurationPageEnum::Command, '/configuration/commands?mode=edit&id=42'];

        yield 'TimePeriod' => [ConfigurationPageEnum::TimePeriod, '/main.php?p=60304&o=c&tp_id=42'];

        yield 'Contact' => [ConfigurationPageEnum::Contact, '/main.php?p=60301&o=c&contact_id=42'];

        yield 'ContactGroup' => [ConfigurationPageEnum::ContactGroup, '/main.php?p=60302&o=c&cg_id=42'];

        yield 'Host' => [ConfigurationPageEnum::Host, '/main.php?p=60101&o=c&host_id=42'];

        yield 'HostTemplate' => [ConfigurationPageEnum::HostTemplate, '/main.php?p=60103&o=c&host_id=42'];

        yield 'HostGroup' => [ConfigurationPageEnum::HostGroup, '/configuration/hosts/groups?mode=edit&id=42'];

        yield 'Service' => [ConfigurationPageEnum::Service, '/main.php?p=60201&o=c&service_id=42'];

        yield 'ServiceByHostGroup' => [ConfigurationPageEnum::ServiceByHostGroup, '/main.php?p=60202&o=c&service_id=42'];

        yield 'ServiceTemplate' => [ConfigurationPageEnum::ServiceTemplate, '/main.php?p=60206&o=c&service_id=42'];

        yield 'ServiceGroup' => [ConfigurationPageEnum::ServiceGroup, '/main.php?p=60203&o=c&sg_id=42'];

        yield 'Trap' => [ConfigurationPageEnum::Trap, '/main.php?p=61701&o=c&traps_id=42'];

        yield 'TrapGroup' => [ConfigurationPageEnum::TrapGroup, '/main.php?p=61705&o=c&id=42'];

        yield 'Manufacturer' => [ConfigurationPageEnum::Manufacturer, '/main.php?p=61702&o=c&id=42'];

        yield 'Escalation' => [ConfigurationPageEnum::Escalation, '/main.php?p=60401&o=c&esc_id=42'];

        yield 'HostDependency' => [ConfigurationPageEnum::HostDependency, '/main.php?p=60407&o=c&dep_id=42'];

        yield 'HostGroupDependency' => [ConfigurationPageEnum::HostGroupDependency, '/main.php?p=60408&o=c&dep_id=42'];

        yield 'ServiceDependency' => [ConfigurationPageEnum::ServiceDependency, '/main.php?p=60409&o=c&dep_id=42'];

        yield 'ServiceGroupDependency' => [ConfigurationPageEnum::ServiceGroupDependency, '/main.php?p=60410&o=c&dep_id=42'];

        yield 'MetaServiceDependency' => [ConfigurationPageEnum::MetaServiceDependency, '/main.php?p=60411&o=c&dep_id=42'];

        yield 'MetaService' => [ConfigurationPageEnum::MetaService, '/main.php?p=60204&o=c&meta_id=42'];

        yield 'Poller' => [ConfigurationPageEnum::Poller, '/main.php?p=60901&o=c&server_id=42'];

        yield 'Engine' => [ConfigurationPageEnum::Engine, '/main.php?p=60903&o=c&nagios_id=42'];

        yield 'Broker' => [ConfigurationPageEnum::Broker, '/main.php?p=60909&o=c&id=42'];

        yield 'Resource' => [ConfigurationPageEnum::Resource, '/main.php?p=60904&o=c&resource_id=42'];

        yield 'AccessGroup' => [ConfigurationPageEnum::AccessGroup, '/main.php?p=50203&o=c&acl_group_id=42'];

        yield 'MenuAccess' => [ConfigurationPageEnum::MenuAccess, '/main.php?p=50201&o=c&acl_topo_id=42'];

        yield 'ResourceAccess' => [ConfigurationPageEnum::ResourceAccess, '/main.php?p=50202&o=c&acl_res_id=42'];

        yield 'ActionAccess' => [ConfigurationPageEnum::ActionAccess, '/main.php?p=50204&o=c&acl_action_id=42'];

        yield 'HostCategory' => [ConfigurationPageEnum::HostCategory, '/main.php?p=60104&o=c&hc_id=42'];

        yield 'HostSeverity' => [ConfigurationPageEnum::HostSeverity, '/main.php?p=60104&o=c&hc_id=42'];

        yield 'ServiceCategory' => [ConfigurationPageEnum::ServiceCategory, '/main.php?p=60209&o=c&sc_id=42'];

        yield 'ServiceSeverity' => [ConfigurationPageEnum::ServiceSeverity, '/main.php?p=60209&o=c&sc_id=42'];

        yield 'AiProvider' => [ConfigurationPageEnum::AiProvider, '/administration/parameters/ai-providers?mode=edit&id=42'];
    }
}
