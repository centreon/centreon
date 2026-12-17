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

namespace Tests\App\MonitoringConfiguration\Infrastructure;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Inserts the configuration rows a service group relates to. Needs a `$connection` and a unique `$tag`.
 */
trait ServiceGroupFixtures
{
    private Connection $connection;

    private string $tag;

    private function insertHost(string $name, string $register = '1', string $activate = '1', ?int $pollerId = null): int
    {
        $hostId = $this->insertRow('host', ['host_name' => "{$name}-{$this->tag}", 'host_register' => $register, 'host_activate' => $activate]);
        if ($pollerId !== null) {
            $this->connection->insert('ns_host_relation', ['nagios_server_id' => $pollerId, 'host_host_id' => $hostId]);
        }

        return $hostId;
    }

    private function insertService(string $description, string $register = '1', string $activate = '1', ?int $templateId = null): int
    {
        return $this->insertRow('service', [
            'service_description' => $description,
            'service_register' => $register,
            'service_activate' => $activate,
            'service_template_model_stm_id' => $templateId,
        ]);
    }

    private function linkHostService(?int $hostId, int $serviceId, ?int $hostGroupId = null): void
    {
        $this->connection->insert('host_service_relation', ['host_host_id' => $hostId, 'service_service_id' => $serviceId, 'hostgroup_hg_id' => $hostGroupId]);
    }

    private function insertHostGroup(string $name, string $activate = '1'): int
    {
        return $this->insertRow('hostgroup', ['hg_name' => "{$name}-{$this->tag}", 'hg_activate' => $activate]);
    }

    private function insertPoller(): int
    {
        return $this->insertRow('nagios_server', [
            'name' => 'poller-' . mb_substr(Uuid::v4()->toBase58(), 0, 30),
            'ns_ip_address' => '127.0.0.1',
            'uid' => (int) hexdec(mb_substr(bin2hex(Uuid::v4()->toBinary()), 0, 15)),
            'updated' => '0',
        ]);
    }

    private function insertServiceGroupRow(string $name, string $activate = '1'): int
    {
        return $this->insertRow('servicegroup', ['sg_name' => "{$name}-{$this->tag}", 'sg_alias' => $name, 'sg_activate' => $activate]);
    }

    private function linkServiceGroup(int $serviceGroupId, ?int $hostId, int $serviceId, ?int $hostGroupId = null): void
    {
        $this->connection->insert('servicegroup_relation', [
            'servicegroup_sg_id' => $serviceGroupId,
            'host_host_id' => $hostId,
            'service_service_id' => $serviceId,
            'hostgroup_hg_id' => $hostGroupId,
        ]);
    }

    /**
     * @param array<string, int|string|null> $row
     */
    private function insertRow(string $table, array $row): int
    {
        $this->connection->insert($table, $row);

        return (int) $this->connection->lastInsertId();
    }
}
