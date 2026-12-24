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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;
use Webmozart\Assert\Assert;

/**
 * Platform switch, ACL and rule fixtures, and side-effect reads for the service group write endpoints. Needs an
 * ApiTestCase using ServiceGroupFixtures and GrantsServiceGroupTopologyRole; call connectDatabases() in setUp() and
 * restorePlatform() in tearDown().
 */
trait ServiceGroupWriteFixtures
{
    private Connection $realTimeConnection;

    /** @var array{mixed, mixed}|null */
    private ?array $previousCloudPlatformEnv = null;

    private function connectDatabases(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;
    }

    /**
     * Rebuilds the kernel with the Cloud flag set, before anything is written: every service reads it at build time.
     */
    private function forceCloudPlatform(): void
    {
        $this->previousCloudPlatformEnv = [$_ENV['IS_CLOUD_PLATFORM'] ?? null, $_SERVER['IS_CLOUD_PLATFORM'] ?? null];
        $_ENV['IS_CLOUD_PLATFORM'] = $_SERVER['IS_CLOUD_PLATFORM'] = '1';

        $kernel = self::$kernel;
        Assert::notNull($kernel);
        $kernel->shutdown();
        $kernel->boot();
        $this->connectDatabases();
    }

    private function restorePlatform(): void
    {
        if ($this->previousCloudPlatformEnv === null) {
            return;
        }

        [$previousEnv, $previousServer] = $this->previousCloudPlatformEnv;
        if ($previousEnv === null) {
            unset($_ENV['IS_CLOUD_PLATFORM']);
        } else {
            $_ENV['IS_CLOUD_PLATFORM'] = $previousEnv;
        }
        if ($previousServer === null) {
            unset($_SERVER['IS_CLOUD_PLATFORM']);
        } else {
            $_SERVER['IS_CLOUD_PLATFORM'] = $previousServer;
        }
        $this->previousCloudPlatformEnv = null;
    }

    /**
     * @param list<int> $serviceGroupIds granted to a restricted user
     *
     * @return int|null the user's Access Group, its change flag reset, null for an admin
     */
    private function loginAs(bool $asAdmin, array $serviceGroupIds): ?int
    {
        if ($asAdmin) {
            $this->login();

            return null;
        }

        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], $serviceGroupIds, $this->tag);
        $this->connection->update('acl_groups', ['acl_group_changed' => 0], ['acl_group_id' => $user['accessGroupId']]);

        return $user['accessGroupId'];
    }

    /**
     * An admin flags every ACL resource; a restricted user flags their Access Group only.
     */
    private function assertAclFlagged(bool $asAdmin, int $resourceId, ?int $accessGroupId): void
    {
        if ($asAdmin) {
            self::assertSame(1, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$resourceId]));

            return;
        }

        Assert::integer($accessGroupId);
        self::assertSame(1, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$accessGroupId]));
        self::assertSame(0, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$resourceId]));
    }

    /**
     * @param list<string> $actions the action types of the group's lines, in order
     * @param array<string, string> $someDetails details of the last line
     */
    private function assertLogged(int $id, array $actions, array $someDetails): void
    {
        self::assertSame(
            $actions,
            $this->realTimeConnection->fetchFirstColumn(
                "SELECT action_type FROM log_action WHERE object_type = 'servicegroup' AND object_id = ? ORDER BY action_log_id",
                [$id],
            ),
        );
        if ($actions === []) {
            return;
        }

        $lineId = $this->realTimeConnection->fetchOne(
            "SELECT MAX(action_log_id) FROM log_action WHERE object_type = 'servicegroup' AND object_id = ?",
            [$id],
        );
        $details = $this->realTimeConnection->fetchAllKeyValue(
            'SELECT field_name, field_value FROM log_action_modification WHERE action_log_id = ?',
            [$lineId],
        );
        foreach ($someDetails as $field => $value) {
            self::assertSame($value, $details[$field] ?? null, $field);
        }
    }

    private function pollerUpdated(int $pollerId): string
    {
        $updated = $this->connection->fetchOne('SELECT updated FROM nagios_server WHERE id = ?', [$pollerId]);
        Assert::string($updated);

        return $updated;
    }

    /**
     * @return list<array{?int, int, ?int}> host, service and host group of each row, by kind, then host, then service
     */
    private function relationRows(int $id): array
    {
        /** @var list<array{host_host_id: int|string|null, service_service_id: int|string, hostgroup_hg_id: int|string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT host_host_id, service_service_id, hostgroup_hg_id FROM servicegroup_relation WHERE servicegroup_sg_id = ?
                 ORDER BY hostgroup_hg_id IS NOT NULL, host_host_id, service_service_id',
            [$id],
        );

        return array_map(
            static fn (array $row): array => [
                $row['host_host_id'] === null ? null : (int) $row['host_host_id'],
                (int) $row['service_service_id'],
                $row['hostgroup_hg_id'] === null ? null : (int) $row['hostgroup_hg_id'],
            ],
            $rows,
        );
    }

    /**
     * @return list<int> the ACL resources holding the group, in id order
     */
    private function aclResourcesOf(int $id): array
    {
        return $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ? ORDER BY acl_res_id', [$id]);
    }

    /**
     * @param list<int|string> $parameters
     */
    private function intValue(string $sql, array $parameters): int
    {
        $value = $this->connection->fetchOne($sql, $parameters);
        Assert::integerish($value);

        return (int) $value;
    }

    /**
     * @param list<int|string> $parameters
     *
     * @return list<int>
     */
    private function intColumn(string $sql, array $parameters): array
    {
        $values = $this->connection->fetchFirstColumn($sql, $parameters);
        Assert::allIntegerish($values);

        return array_map(static fn (mixed $value): int => (int) $value, $values);
    }

    private function insertAclResource(): int
    {
        $name = 'resource-' . Uuid::v4()->toRfc4122();

        return $this->insertRow('acl_resources', ['acl_res_name' => $name, 'acl_res_alias' => $name, 'acl_res_activate' => '1', 'changed' => 0]);
    }

    private function insertRule(string $name): int
    {
        return $this->insertRow('acl_groups', [
            'acl_group_name' => "{$name}-{$this->tag}",
            'acl_group_alias' => "{$name}-{$this->tag}",
            'acl_group_activate' => '1',
            'cloud_specific' => 1,
        ]);
    }

    /**
     * @return array{int, int, int} a rule whose service group filter holds the group, its dataset and the filter, the
     *                              dataset linked to the group
     */
    private function insertLinkedRule(string $name, int $serviceGroupId): array
    {
        $ruleId = $this->insertRule($name);
        $datasetId = $this->insertRow('acl_resources', [
            'acl_res_name' => "dataset_for_rule_{$name}_1",
            'acl_res_alias' => "dataset_for_rule_{$name}_1",
            'acl_res_activate' => '1',
            'cloud_specific' => 1,
            'changed' => 0,
        ]);
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $datasetId, 'acl_group_id' => $ruleId]);
        $filterId = $this->insertRow('dataset_filters', [
            'type' => 'servicegroup',
            'acl_resource_id' => $datasetId,
            'acl_group_id' => $ruleId,
            'resource_ids' => (string) $serviceGroupId,
        ]);
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $datasetId, 'sg_id' => $serviceGroupId]);

        return [$ruleId, $datasetId, $filterId];
    }
}
