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

namespace Tests\App\ActivityLogging\Infrastructure\Dbal;

use App\ActivityLogging\Domain\Aggregate\ConfigurationPageEnum;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Infrastructure\Dbal\DbalTargetPageRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DbalTargetPageRepositoryTest extends KernelTestCase
{
    /**
     * @param \Closure(self, string): int $createTarget
     */
    #[DataProvider('provideTargets')]
    public function testItFindsThePageOfAnExistingTargetAndNoneOtherwise(TargetTypeEnum $type, \Closure $createTarget, ?ConfigurationPageEnum $expected): void
    {
        $name = mb_substr('page-' . Uuid::v4()->toRfc4122(), 0, 40);
        $target = new Target(new TargetId($createTarget($this, $name)), new TargetName($name), $type);

        self::assertSame($expected, (new DbalTargetPageRepository($this->connection()))->findPage($target));
    }

    /**
     * @return iterable<string, array{TargetTypeEnum, \Closure(self, string): int, ?ConfigurationPageEnum}>
     */
    public static function provideTargets(): iterable
    {
        yield 'missing row' => [TargetTypeEnum::Command, static fn (self $test, string $name): int => 2_000_000_000 - random_int(0, 1_000_000), null];

        yield 'contact' => [TargetTypeEnum::Contact, static fn (self $test, string $name): int => $test->insert('contact', ['contact_name' => $name, 'contact_alias' => $name, 'contact_register' => 1]), ConfigurationPageEnum::Contact];

        yield 'contact template' => [TargetTypeEnum::Contact, static fn (self $test, string $name): int => $test->insert('contact', ['contact_name' => $name, 'contact_alias' => $name, 'contact_register' => 0]), null];

        yield 'host' => [TargetTypeEnum::Host, static fn (self $test, string $name): int => $test->insertHost($name, '1'), ConfigurationPageEnum::Host];

        yield 'host template' => [TargetTypeEnum::Host, static fn (self $test, string $name): int => $test->insertHost($name, '0'), ConfigurationPageEnum::HostTemplate];

        yield 'meta host' => [TargetTypeEnum::Host, static fn (self $test, string $name): int => $test->insertHost($name, '2'), null];

        yield 'service on a host' => [TargetTypeEnum::Service, static fn (self $test, string $name): int => $test->insertService($name, '1', onHost: true, onHostGroup: true), ConfigurationPageEnum::Service];

        yield 'service on host groups only' => [TargetTypeEnum::Service, static fn (self $test, string $name): int => $test->insertService($name, '1', onHost: false, onHostGroup: true), ConfigurationPageEnum::ServiceByHostGroup];

        yield 'service template' => [TargetTypeEnum::Service, static fn (self $test, string $name): int => $test->insertService($name, '0', onHost: false, onHostGroup: false), ConfigurationPageEnum::ServiceTemplate];

        yield 'meta service' => [TargetTypeEnum::Service, static fn (self $test, string $name): int => $test->insertService($name, '2', onHost: true, onHostGroup: false), null];

        yield 'host category' => [TargetTypeEnum::HostCategory, static fn (self $test, string $name): int => $test->insert('hostcategories', ['hc_name' => $name, 'hc_alias' => $name, 'level' => null]), ConfigurationPageEnum::HostCategory];

        yield 'host severity logged as a category' => [TargetTypeEnum::HostCategory, static fn (self $test, string $name): int => $test->insert('hostcategories', ['hc_name' => $name, 'hc_alias' => $name, 'level' => 1]), null];

        yield 'host severity' => [TargetTypeEnum::HostSeverity, static fn (self $test, string $name): int => $test->insert('hostcategories', ['hc_name' => $name, 'hc_alias' => $name, 'level' => 1]), ConfigurationPageEnum::HostSeverity];

        yield 'host category logged as a severity' => [TargetTypeEnum::HostSeverity, static fn (self $test, string $name): int => $test->insert('hostcategories', ['hc_name' => $name, 'hc_alias' => $name, 'level' => null]), null];

        yield 'service category' => [TargetTypeEnum::ServiceCategory, static fn (self $test, string $name): int => $test->insert('service_categories', ['sc_name' => $name, 'sc_description' => $name, 'level' => null]), ConfigurationPageEnum::ServiceCategory];

        yield 'service severity logged as a category' => [TargetTypeEnum::ServiceCategory, static fn (self $test, string $name): int => $test->insert('service_categories', ['sc_name' => $name, 'sc_description' => $name, 'level' => 1]), null];

        yield 'service severity' => [TargetTypeEnum::ServiceSeverity, static fn (self $test, string $name): int => $test->insert('service_categories', ['sc_name' => $name, 'sc_description' => $name, 'level' => 1]), ConfigurationPageEnum::ServiceSeverity];

        yield 'service category logged as a severity' => [TargetTypeEnum::ServiceSeverity, static fn (self $test, string $name): int => $test->insert('service_categories', ['sc_name' => $name, 'sc_description' => $name, 'level' => null]), null];

        yield 'command' => [TargetTypeEnum::Command, static fn (self $test, string $name): int => $test->insert('command', ['command_name' => $name]), ConfigurationPageEnum::Command];

        yield 'timeperiod' => [TargetTypeEnum::TimePeriod, static fn (self $test, string $name): int => $test->insert('timeperiod', ['tp_name' => $name]), ConfigurationPageEnum::TimePeriod];

        yield 'contactgroup' => [TargetTypeEnum::ContactGroup, static fn (self $test, string $name): int => $test->insert('contactgroup', ['cg_name' => $name]), ConfigurationPageEnum::ContactGroup];

        yield 'hostgroup' => [TargetTypeEnum::HostGroup, static fn (self $test, string $name): int => $test->insert('hostgroup', ['hg_name' => $name]), ConfigurationPageEnum::HostGroup];

        yield 'servicegroup' => [TargetTypeEnum::ServiceGroup, static fn (self $test, string $name): int => $test->insert('servicegroup', ['sg_name' => $name]), ConfigurationPageEnum::ServiceGroup];

        yield 'trap' => [TargetTypeEnum::Trap, static fn (self $test, string $name): int => $test->insert('traps', ['traps_name' => $name]), ConfigurationPageEnum::Trap];

        yield 'trapgroup' => [TargetTypeEnum::TrapGroup, static fn (self $test, string $name): int => $test->insert('traps_group', ['traps_group_name' => $name]), ConfigurationPageEnum::TrapGroup];

        yield 'manufacturer' => [TargetTypeEnum::Manufacturer, static fn (self $test, string $name): int => $test->insert('traps_vendor', ['name' => $name]), ConfigurationPageEnum::Manufacturer];

        yield 'escalation' => [TargetTypeEnum::Escalation, static fn (self $test, string $name): int => $test->insert('escalation', ['esc_name' => $name]), ConfigurationPageEnum::Escalation];

        yield 'hostdependency' => [TargetTypeEnum::HostDependency, static fn (self $test, string $name): int => $test->insert('dependency', ['dep_name' => $name]), ConfigurationPageEnum::HostDependency];

        yield 'hostgroupdependency' => [TargetTypeEnum::HostGroupDependency, static fn (self $test, string $name): int => $test->insert('dependency', ['dep_name' => $name]), ConfigurationPageEnum::HostGroupDependency];

        yield 'servicedependency' => [TargetTypeEnum::ServiceDependency, static fn (self $test, string $name): int => $test->insert('dependency', ['dep_name' => $name]), ConfigurationPageEnum::ServiceDependency];

        yield 'servicegroupdependency' => [TargetTypeEnum::ServiceGroupDependency, static fn (self $test, string $name): int => $test->insert('dependency', ['dep_name' => $name]), ConfigurationPageEnum::ServiceGroupDependency];

        yield 'metaservicedependency' => [TargetTypeEnum::MetaServiceDependency, static fn (self $test, string $name): int => $test->insert('dependency', ['dep_name' => $name]), ConfigurationPageEnum::MetaServiceDependency];

        yield 'metaservice' => [TargetTypeEnum::MetaService, static fn (self $test, string $name): int => $test->insert('meta_service', ['meta_name' => $name]), ConfigurationPageEnum::MetaService];

        yield 'poller' => [TargetTypeEnum::Poller, static fn (self $test, string $name): int => $test->insert('nagios_server', ['name' => $name, 'uid' => random_int(1, PHP_INT_MAX)]), ConfigurationPageEnum::Poller];

        yield 'engine' => [TargetTypeEnum::Engine, static fn (self $test, string $name): int => $test->insert('cfg_nagios', ['nagios_name' => $name]), ConfigurationPageEnum::Engine];

        yield 'broker' => [TargetTypeEnum::Broker, static fn (self $test, string $name): int => $test->insert('cfg_centreonbroker', ['config_name' => $name, 'config_filename' => $name, 'ns_nagios_server' => 0]), ConfigurationPageEnum::Broker];

        yield 'resource' => [TargetTypeEnum::Resource, static fn (self $test, string $name): int => $test->insert('cfg_resource', ['resource_name' => $name]), ConfigurationPageEnum::Resource];

        yield 'accessgroup' => [TargetTypeEnum::AccessGroup, static fn (self $test, string $name): int => $test->insert('acl_groups', ['acl_group_name' => $name]), ConfigurationPageEnum::AccessGroup];

        yield 'menuaccess' => [TargetTypeEnum::MenuAccess, static fn (self $test, string $name): int => $test->insert('acl_topology', ['acl_topo_name' => $name]), ConfigurationPageEnum::MenuAccess];

        yield 'resourceaccess' => [TargetTypeEnum::ResourceAccess, static fn (self $test, string $name): int => $test->insert('acl_resources', ['acl_res_name' => $name]), ConfigurationPageEnum::ResourceAccess];

        yield 'actionaccess' => [TargetTypeEnum::ActionAccess, static fn (self $test, string $name): int => $test->insert('acl_actions', ['acl_action_name' => $name]), ConfigurationPageEnum::ActionAccess];

        yield 'ai provider' => [TargetTypeEnum::AiProvider, static fn (self $test, string $name): int => $test->insert('ai_provider_configuration', ['type' => 'openai', 'name' => $name, 'configuration' => '{}', 'created_at' => 1, 'updated_at' => 1]), ConfigurationPageEnum::AiProvider];
    }

    /**
     * @param array<string, int|string|null> $columns
     */
    private function insert(string $table, array $columns): int
    {
        $this->connection()->insert($table, $columns);

        return (int) $this->connection()->lastInsertId();
    }

    private function insertHost(string $name, string $register): int
    {
        return $this->insert('host', ['host_name' => $name, 'host_register' => $register]);
    }

    private function insertService(string $name, string $register, bool $onHost, bool $onHostGroup): int
    {
        $serviceId = $this->insert('service', ['service_description' => $name, 'service_register' => $register]);
        if ($onHost) {
            $this->insert('host_service_relation', ['host_host_id' => $this->insertHost("{$name}-host", '1'), 'service_service_id' => $serviceId]);
        }

        if ($onHostGroup) {
            $this->insert('host_service_relation', ['hostgroup_hg_id' => $this->insert('hostgroup', ['hg_name' => "{$name}-group"]), 'service_service_id' => $serviceId]);
        }

        return $serviceId;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);

        return $connection;
    }
}
