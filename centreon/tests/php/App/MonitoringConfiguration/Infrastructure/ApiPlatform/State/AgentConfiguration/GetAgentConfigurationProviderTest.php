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

use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentConfigurationResource;

final class GetAgentConfigurationProviderTest extends AgentConfigurationApiTestCase
{
    public function testItRequiresAuthenticationAndThePage(): void
    {
        $id = $this->insertAgentConfiguration('agents', [$this->insertPoller('poller')]);
        $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertResponseStatusCodeSame(401);

        $this->loginWithoutPermission();
        $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertResponseStatusCodeSame(403);
    }

    public function testItGetsATelegrafConfiguration(): void
    {
        $pollerId = $this->insertPoller('poller');
        $id = $this->insertAgentConfiguration('agents', [$pollerId]);
        $this->login();

        $configuration = $this->getAgentConfiguration($id);

        self::assertMatchesResourceItemJsonSchema(AgentConfigurationResource::class);
        self::assertJsonContains([
            'id' => $id,
            'name' => 'agents',
            'type' => 'telegraf',
            'connection_mode' => 'secure',
            'pollers' => [['id' => $pollerId, 'name' => 'poller', 'is_central' => false]],
            'telegraf' => $this->withoutMetadata($this->telegraf()),
        ]);
        self::assertArrayNotHasKey('centreon_agent', $configuration);
    }

    public function testItGetsACentreonAgentConfigurationWithItsHosts(): void
    {
        $hostId = $this->insertHost('server');
        $host = ['address' => '192.0.2.2', 'port' => 4317, 'poller_ca_name' => 'ca', 'token' => ['name' => 'token', 'creator_id' => 1]];
        $id = $this->insertAgentConfiguration('agents', [$this->insertPoller('poller')], 'centreon-agent', [
            'poller_initiated' => true,
            'tokens' => [['name' => 'token', 'creator_id' => 1]],
            'hosts' => [['id' => $hostId, 'poller_ca_certificate' => null, ...$host], ['id' => $hostId + 1000, 'poller_ca_certificate' => null, ...$host]],
        ]);
        $this->login();

        $configuration = $this->getAgentConfiguration($id);

        self::assertJsonContains([
            'type' => 'centreon-agent',
            'centreon_agent' => [
                'agent_initiated' => true,
                'poller_initiated' => true,
                'port' => 4317,
                'tokens' => [['name' => 'token', 'creator_id' => 1]],
                'create_host_auto' => false,
                'hosts' => [['id' => $hostId, 'name' => 'server', ...$host], ['id' => $hostId + 1000, ...$host]],
            ],
        ]);
        self::assertArrayNotHasKey('telegraf', $configuration);
    }

    public function testItGetsAConfigurationStoredByAFormerVersion(): void
    {
        $id = $this->insertAgentConfiguration('agents', [$this->insertPoller('poller')], 'centreon-agent');
        $this->connection->update('agent_configuration', ['configuration' => json_encode([
            'agent_initiated' => false,
            'poller_initiated' => true,
            'otel_public_certificate' => null,
            'otel_ca_certificate' => null,
            'otel_private_key' => null,
            'hosts' => [['id' => 1, 'address' => '192.0.2.2', 'port' => 4317, 'poller_ca_certificate' => null, 'token' => null]],
        ], JSON_THROW_ON_ERROR)], ['id' => $id]);
        $this->login();

        $this->getAgentConfiguration($id);

        self::assertJsonContains(['centreon_agent' => ['tokens' => [], 'create_host_auto' => false]]);
    }

    public function testItIsUnknownToAUserWhoDoesNotReachEveryPoller(): void
    {
        $pollerId = $this->insertPoller('reached');
        $id = $this->insertAgentConfiguration('agents', [$pollerId, $this->insertPoller('hidden')]);
        $this->loginAsEditor([$pollerId]);

        foreach ([$id, $id + 1000] as $unknownId) {
            $this->request('GET', self::ENDPOINT . '/' . $unknownId);
            self::assertResponseStatusCodeSame(404);
        }
    }
}
