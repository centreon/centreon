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

namespace App\ActivityLogging\Infrastructure\Dbal;

use App\ActivityLogging\Domain\Aggregate\ConfigurationPageEnum;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Repository\TargetPageRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Looks the target up in the configuration database, one query on the table its page lists.
 */
final readonly class DbalTargetPageRepository implements TargetPageRepository
{
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
    ) {
    }

    public function findPage(Target $target): ?ConfigurationPageEnum
    {
        $id = $target->id->value;

        return match ($target->type) {
            TargetTypeEnum::Command => $this->exists('command', 'command_id', $id) ? ConfigurationPageEnum::Command : null,
            TargetTypeEnum::TimePeriod => $this->exists('timeperiod', 'tp_id', $id) ? ConfigurationPageEnum::TimePeriod : null,
            TargetTypeEnum::Contact => $this->exists('contact', 'contact_id', $id, 'contact_register = 1') ? ConfigurationPageEnum::Contact : null,
            TargetTypeEnum::ContactGroup => $this->exists('contactgroup', 'cg_id', $id) ? ConfigurationPageEnum::ContactGroup : null,
            TargetTypeEnum::Host, TargetTypeEnum::HostTemplate => $this->findHostPage($id),
            TargetTypeEnum::HostGroup => $this->exists('hostgroup', 'hg_id', $id) ? ConfigurationPageEnum::HostGroup : null,
            TargetTypeEnum::Service => $this->findServicePage($id),
            TargetTypeEnum::ServiceGroup => $this->exists('servicegroup', 'sg_id', $id) ? ConfigurationPageEnum::ServiceGroup : null,
            TargetTypeEnum::Trap => $this->exists('traps', 'traps_id', $id) ? ConfigurationPageEnum::Trap : null,
            TargetTypeEnum::TrapGroup => $this->exists('traps_group', 'traps_group_id', $id) ? ConfigurationPageEnum::TrapGroup : null,
            TargetTypeEnum::Manufacturer => $this->exists('traps_vendor', 'id', $id) ? ConfigurationPageEnum::Manufacturer : null,
            TargetTypeEnum::Escalation => $this->exists('escalation', 'esc_id', $id) ? ConfigurationPageEnum::Escalation : null,
            TargetTypeEnum::HostDependency => $this->exists('dependency', 'dep_id', $id) ? ConfigurationPageEnum::HostDependency : null,
            TargetTypeEnum::HostGroupDependency => $this->exists('dependency', 'dep_id', $id) ? ConfigurationPageEnum::HostGroupDependency : null,
            TargetTypeEnum::ServiceDependency => $this->exists('dependency', 'dep_id', $id) ? ConfigurationPageEnum::ServiceDependency : null,
            TargetTypeEnum::ServiceGroupDependency => $this->exists('dependency', 'dep_id', $id) ? ConfigurationPageEnum::ServiceGroupDependency : null,
            TargetTypeEnum::MetaServiceDependency => $this->exists('dependency', 'dep_id', $id) ? ConfigurationPageEnum::MetaServiceDependency : null,
            TargetTypeEnum::MetaService => $this->exists('meta_service', 'meta_id', $id) ? ConfigurationPageEnum::MetaService : null,
            TargetTypeEnum::Poller => $this->exists('nagios_server', 'id', $id) ? ConfigurationPageEnum::Poller : null,
            TargetTypeEnum::Engine => $this->exists('cfg_nagios', 'nagios_id', $id) ? ConfigurationPageEnum::Engine : null,
            TargetTypeEnum::Broker => $this->exists('cfg_centreonbroker', 'config_id', $id) ? ConfigurationPageEnum::Broker : null,
            TargetTypeEnum::Resource => $this->exists('cfg_resource', 'resource_id', $id) ? ConfigurationPageEnum::Resource : null,
            TargetTypeEnum::AccessGroup => $this->exists('acl_groups', 'acl_group_id', $id) ? ConfigurationPageEnum::AccessGroup : null,
            TargetTypeEnum::MenuAccess => $this->exists('acl_topology', 'acl_topo_id', $id) ? ConfigurationPageEnum::MenuAccess : null,
            TargetTypeEnum::ResourceAccess => $this->exists('acl_resources', 'acl_res_id', $id) ? ConfigurationPageEnum::ResourceAccess : null,
            TargetTypeEnum::ActionAccess => $this->exists('acl_actions', 'acl_action_id', $id) ? ConfigurationPageEnum::ActionAccess : null,
            TargetTypeEnum::HostCategory => $this->exists('hostcategories', 'hc_id', $id, 'level IS NULL') ? ConfigurationPageEnum::HostCategory : null,
            TargetTypeEnum::HostSeverity => $this->exists('hostcategories', 'hc_id', $id, 'level IS NOT NULL') ? ConfigurationPageEnum::HostSeverity : null,
            TargetTypeEnum::ServiceCategory => $this->exists('service_categories', 'sc_id', $id, 'level IS NULL') ? ConfigurationPageEnum::ServiceCategory : null,
            TargetTypeEnum::ServiceSeverity => $this->exists('service_categories', 'sc_id', $id, 'level IS NOT NULL') ? ConfigurationPageEnum::ServiceSeverity : null,
            TargetTypeEnum::AiProvider => $this->exists('ai_provider_configuration', 'id', $id) ? ConfigurationPageEnum::AiProvider : null,
        };
    }

    private function exists(string $table, string $idColumn, int $id, ?string $condition = null): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from($table)
            ->where($qb->expr()->eq($idColumn, $qb->createNamedParameter($id)))
            ->setMaxResults(1);
        if ($condition !== null) {
            $qb->andWhere($condition);
        }

        return $qb->executeQuery()->fetchOne() !== false;
    }

    private function findHostPage(int $id): ?ConfigurationPageEnum
    {
        $qb = $this->connection->createQueryBuilder();
        $register = $qb->select('host_register')
            ->from('host')
            ->where($qb->expr()->eq('host_id', $qb->createNamedParameter($id)))
            ->executeQuery()
            ->fetchOne();

        // a virtual host (register 2 or 3) has no page
        return match ($register) {
            '1' => ConfigurationPageEnum::Host,
            '0' => ConfigurationPageEnum::HostTemplate,
            default => null,
        };
    }

    private function findServicePage(int $id): ?ConfigurationPageEnum
    {
        $qb = $this->connection->createQueryBuilder();
        $linkedTo = static fn (string $column): string => 'EXISTS (SELECT 1 FROM host_service_relation r'
            . " WHERE r.service_service_id = s.service_id AND r.{$column} IS NOT NULL)";
        /** @var array{service_register: string, on_host: int|string, on_host_group: int|string}|false $row */
        $row = $qb->select('s.service_register', $linkedTo('host_host_id') . ' AS on_host', $linkedTo('hostgroup_hg_id') . ' AS on_host_group')
            ->from('service', 's')
            ->where($qb->expr()->eq('s.service_id', $qb->createNamedParameter($id)))
            ->executeQuery()
            ->fetchAssociative();

        if ($row === false) {
            return null;
        }

        // a service linked to host groups only is edited from the "by host group" page; a virtual one has no page
        return match ($row['service_register']) {
            '1' => (int) $row['on_host'] === 0 && (int) $row['on_host_group'] === 1
                ? ConfigurationPageEnum::ServiceByHostGroup
                : ConfigurationPageEnum::Service,
            '0' => ConfigurationPageEnum::ServiceTemplate,
            default => null,
        };
    }
}
