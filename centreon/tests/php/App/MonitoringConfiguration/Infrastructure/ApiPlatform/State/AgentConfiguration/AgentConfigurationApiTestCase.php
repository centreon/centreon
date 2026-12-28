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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration;

use Doctrine\DBAL\Connection;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

/**
 * Rows and users of the agent configurations operations.
 */
abstract class AgentConfigurationApiTestCase extends ApiTestCase
{
    protected const ENDPOINT = '/api/configuration/agent-configurations';

    // topology pages whose hierarchy builds ROLE_CONFIGURATION_AGENTS_RW (www/install/insertTopology.sql)
    private const AGENTS_TOPOLOGY_PAGES = [6, 621];
    private const ACL_ACCESS_READ_WRITE = 1;

    protected Connection $connection;

    /** @var ?array{mixed, mixed} */
    private ?array $previousPlatform = null;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
    }

    protected function tearDown(): void
    {
        if ($this->previousPlatform !== null) {
            [$_ENV['IS_CLOUD_PLATFORM'], $_SERVER['IS_CLOUD_PLATFORM']] = $this->previousPlatform;
            if ($_ENV['IS_CLOUD_PLATFORM'] === null) {
                unset($_ENV['IS_CLOUD_PLATFORM']);
            }
            if ($_SERVER['IS_CLOUD_PLATFORM'] === null) {
                unset($_SERVER['IS_CLOUD_PLATFORM']);
            }
        }

        parent::tearDown();
    }

    protected function onACloudPlatform(): void
    {
        $this->previousPlatform = [$_ENV['IS_CLOUD_PLATFORM'] ?? null, $_SERVER['IS_CLOUD_PLATFORM'] ?? null];
        $_ENV['IS_CLOUD_PLATFORM'] = '1';
        $_SERVER['IS_CLOUD_PLATFORM'] = '1';
    }

    protected function insertPoller(string $name, bool $isLocal = false): int
    {
        $this->connection->insert('nagios_server', [
            'name' => $name,
            'localhost' => $isLocal ? '1' : '0',
            'ns_ip_address' => '192.0.2.1',
            'uid' => random_int(100000000000001, 999999999999999),
            'updated' => '0',
        ]);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('cfg_nagios', ['nagios_name' => $name, 'nagios_server_id' => $id, 'nagios_activate' => '1']);

        return $id;
    }

    protected function insertHost(string $name): int
    {
        $this->connection->insert('host', [
            'host_name' => $name,
            'host_address' => '192.0.2.2',
            'host_activate' => '1',
            'host_register' => '1',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $columns
     */
    protected function insertToken(string $name, int $creatorId, array $columns = []): void
    {
        $this->connection->insert('authentication_tokens', [
            'token_name' => $name,
            'creator_id' => $creatorId,
            'creation_date' => time(),
            'type' => 'cma',
            'is_revoked' => 0,
            ...$columns,
        ]);
    }

    /**
     * @param list<int> $pollerIds
     * @param array<string, mixed> $parameters
     */
    protected function insertAgentConfiguration(string $name, array $pollerIds, string $type = 'telegraf', array $parameters = []): int
    {
        $this->connection->insert('agent_configuration', [
            'name' => $name,
            'type' => $type,
            'connection_mode' => 'secure',
            'configuration' => json_encode([
                ...($type === 'telegraf' ? $this->telegraf() : $this->centreonAgent()),
                ...$parameters,
            ], JSON_THROW_ON_ERROR),
        ]);
        $id = (int) $this->connection->lastInsertId();
        foreach ($pollerIds as $pollerId) {
            $this->connection->insert('ac_poller_relation', ['ac_id' => $id, 'poller_id' => $pollerId]);
        }

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    protected function telegraf(): array
    {
        return [
            'conf_server_port' => 1443,
            'conf_certificate' => '/etc/pki/conf.crt',
            'conf_private_key' => '/etc/pki/conf.key',
            'otel_public_certificate' => '/etc/pki/otel.crt',
            'otel_ca_certificate' => null,
            'otel_private_key' => '/etc/pki/otel.key',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function centreonAgent(): array
    {
        return [
            'agent_initiated' => true,
            'poller_initiated' => false,
            'port' => 4317,
            'otel_public_certificate' => null,
            'otel_ca_certificate' => null,
            'otel_private_key' => null,
            'tokens' => [],
            'create_host_auto' => false,
            'hosts' => [],
        ];
    }

    /**
     * Logs in a new non-admin user holding the Agents page, whose access group reaches the given pollers only.
     *
     * @param list<int> $pollerIds
     *
     * @return array{contactId: int, accessGroupId: int}
     */
    protected function loginAsEditor(array $pollerIds): array
    {
        $username = bin2hex(random_bytes(8));
        self::createApiUser($this->connection, $username, admin: false, actions: ['top_counter']);
        $contactId = $this->contactId($username);
        $accessGroupId = $this->fetchInt('SELECT acl_group_id FROM acl_group_contacts_relations WHERE contact_contact_id = ?', $contactId);

        $this->connection->insert('acl_topology', [
            'acl_topo_name' => $username,
            'acl_topo_alias' => $username,
            'acl_topo_activate' => '1',
        ]);
        $aclTopologyId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $accessGroupId, 'acl_topology_id' => $aclTopologyId]);
        foreach (self::AGENTS_TOPOLOGY_PAGES as $page) {
            $this->connection->insert('acl_topology_relations', [
                'topology_topology_id' => $this->fetchInt('SELECT topology_id FROM topology WHERE topology_page = ?', $page),
                'acl_topo_id' => $aclTopologyId,
                'access_right' => self::ACL_ACCESS_READ_WRITE,
            ]);
        }

        $this->connection->insert('acl_resources', ['acl_res_name' => $username, 'acl_res_alias' => $username, 'acl_res_activate' => '1']);
        $aclResourceId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $aclResourceId, 'acl_group_id' => $accessGroupId]);
        foreach ($pollerIds as $pollerId) {
            $this->connection->insert('acl_resources_poller_relations', ['acl_res_id' => $aclResourceId, 'poller_id' => $pollerId]);
        }

        $this->login($username);

        return ['contactId' => $contactId, 'accessGroupId' => $accessGroupId];
    }

    protected function loginWithoutPermission(): void
    {
        $username = bin2hex(random_bytes(8));
        self::createApiUser($this->connection, $username, admin: false);
        $this->login($username);
    }

    protected function contactId(string $alias = 'admin'): int
    {
        return $this->fetchInt('SELECT contact_id FROM contact WHERE contact_alias = ?', $alias);
    }

    protected function isPollerFlagged(int $pollerId): bool
    {
        return $this->connection->fetchOne('SELECT updated FROM nagios_server WHERE id = ?', [$pollerId]) === '1';
    }

    /**
     * @return array<mixed>
     */
    protected function getAgentConfiguration(int $id): array
    {
        $response = $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertResponseIsSuccessful();

        return $this->withoutMetadata($response->toArray());
    }

    /**
     * The data of a response: neither the JSON-LD keys, some of which are generated, nor the null values an expectation
     * holds and a response leaves out.
     *
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    protected function withoutMetadata(array $data): array
    {
        $kept = [];
        foreach ($data as $key => $value) {
            if ($value !== null && ! str_starts_with((string) $key, '@')) {
                $kept[$key] = is_array($value) ? $this->withoutMetadata($value) : $value;
            }
        }

        return $kept;
    }

    private function fetchInt(string $sql, int|string $parameter): int
    {
        $value = $this->connection->fetchOne($sql, [$parameter]);
        Assert::integerish($value);

        return (int) $value;
    }
}
