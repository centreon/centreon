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

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\CmaConfigurationParameters;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class UpdateAgentConfigurationProcessorTest extends AgentConfigurationApiTestCase
{
    public function testItRequiresAuthenticationAndThePage(): void
    {
        $pollerId = $this->insertPoller('poller');
        $id = $this->insertAgentConfiguration('agents', [$pollerId]);
        $this->update($id, [$pollerId]);
        self::assertResponseStatusCodeSame(401);

        $this->loginWithoutPermission();
        $this->update($id, [$pollerId]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testItReplacesTheConfiguration(): void
    {
        $removedPollerId = $this->insertPoller('removed');
        $addedPollerId = $this->insertPoller('added');
        $id = $this->insertAgentConfiguration('agents', [$removedPollerId]);
        $this->login();

        $response = $this->update($id, [$addedPollerId], [
            'name' => 'renamed',
            'connection_mode' => 'no-tls',
            'telegraf' => ['conf_server_port' => 2443],
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame($this->withoutMetadata($response->toArray()), $this->getAgentConfiguration($id));
        self::assertJsonContains([
            'name' => 'renamed',
            'connection_mode' => 'no-tls',
            'pollers' => [['id' => $addedPollerId]],
            'telegraf' => ['conf_server_port' => 2443],
        ]);
        self::assertTrue($this->isPollerFlagged($removedPollerId));
        self::assertTrue($this->isPollerFlagged($addedPollerId));
        self::assertSame([], $this->brokerModules($removedPollerId));
        self::assertSame([CmaConfigurationParameters::BROKER_MODULE_DIRECTIVE], $this->brokerModules($addedPollerId));

        $this->update($id, [$addedPollerId]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->brokerModules($addedPollerId));
    }

    public function testItStoresTheParametersOfACentreonAgent(): void
    {
        $pollerId = $this->insertPoller('poller');
        $hostId = $this->insertHost('server');
        $token = ['name' => 'token', 'creator_id' => $this->contactId()];
        $this->insertToken('token', $token['creator_id']);
        $id = $this->insertAgentConfiguration('agents', [$pollerId], 'centreon-agent', ['create_host_auto' => true]);
        $this->login();

        $parameters = [
            ...$this->centreonAgent(),
            'poller_initiated' => true,
            'port' => 4318,
            'otel_public_certificate' => '/etc/pki/otel.crt',
            'otel_private_key' => '/etc/pki/otel.key',
            'tokens' => [$token],
            'hosts' => [['id' => $hostId, 'address' => '192.0.2.3', 'port' => 4319, 'token' => $token, 'poller_ca_certificate' => '/etc/pki/ca.crt', 'poller_ca_name' => 'ca']],
        ];
        $this->update($id, [$pollerId], ['telegraf' => null, 'centreon_agent' => $parameters]);

        self::assertResponseIsSuccessful();
        self::assertEquals($parameters, $this->storedParameters($id));
    }

    public function testItRepairsParametersThatAreNoLongerAccepted(): void
    {
        $pollerId = $this->insertPoller('poller');
        $hostId = $this->insertHost('server');
        $adminId = $this->contactId();
        $this->insertToken('new token', $adminId);
        $id = $this->insertAgentConfiguration('agents', [$pollerId], 'centreon-agent');
        $this->storeParameters($id, $this->parametersNoLongerAccepted());
        $this->login();

        $host = ['id' => $hostId, 'address' => ' 192.0.2.2 ', 'port' => 4317, 'token' => ['name' => 'new token', 'creator_id' => $adminId]];
        $response = $this->update($id, [$pollerId], ['telegraf' => null, 'centreon_agent' => ['poller_initiated' => true, 'hosts' => [['id' => null, 'port' => 0] + $host]]]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('[centreon_agent.hosts[0].id] ', $this->errorMessage($response));
        self::assertEquals($this->parametersNoLongerAccepted(), $this->storedParameters($id));

        $this->update($id, [$pollerId], ['telegraf' => null, 'centreon_agent' => ['poller_initiated' => true, 'hosts' => [$host]]]);
        self::assertResponseIsSuccessful();
        self::assertJsonContains(['centreon_agent' => ['hosts' => [['id' => $hostId, 'address' => '192.0.2.2', 'port' => 4317]]]]);
    }

    public function testItKeepsTheHostsTheUserCannotAccess(): void
    {
        $pollerId = $this->insertPoller('poller');
        $hostId = $this->insertHost('server');
        // even without a name
        $hiddenHostId = $this->insertHost('');
        // expired since it was chosen
        $token = ['name' => 'expired', 'creator_id' => $this->contactId()];
        $host = ['address' => '192.0.2.2', 'port' => 4317, 'poller_ca_certificate' => null, 'poller_ca_name' => null, 'token' => $token];
        $hidden = ['id' => $hiddenHostId, ...$host];
        $id = $this->insertAgentConfiguration('agents', [$pollerId], 'centreon-agent', [
            'agent_initiated' => false,
            'poller_initiated' => true,
            'hosts' => [$hidden, ['id' => $hostId, ...$host]],
        ]);
        ['contactId' => $contactId, 'accessGroupId' => $accessGroupId] = $this->loginAsEditor([$pollerId]);
        $this->grantHost($hostId, $accessGroupId);

        $changed = ['id' => $hostId, ...$host, 'port' => 4318];
        $this->update($id, [$pollerId], ['telegraf' => null, 'centreon_agent' => ['poller_initiated' => true, 'hosts' => [$changed]]]);
        self::assertResponseIsSuccessful();
        self::assertJsonContains(['centreon_agent' => ['hidden_hosts_count' => 1]]);
        self::assertEquals([$changed, $hidden], $this->storedParameters($id)['hosts']);

        $this->update($id, [$pollerId], ['telegraf' => null, 'centreon_agent' => ['poller_initiated' => true]]);
        self::assertResponseIsSuccessful();
        self::assertEquals([$hidden], $this->storedParameters($id)['hosts']);

        $response = $this->update($id, [$pollerId], ['telegraf' => null, 'centreon_agent' => ['poller_initiated' => true, 'hosts' => [$hidden]]]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringStartsWith('[centreon_agent] ', $this->errorMessage($response));
        self::assertEquals([$hidden], $this->storedParameters($id)['hosts']);

        $this->insertToken('own', $contactId);
        $response = $this->update($id, [$pollerId], ['telegraf' => null, 'centreon_agent' => [
            ...$this->centreonAgent(),
            'tokens' => [['name' => 'own', 'creator_id' => $contactId]],
        ]]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringStartsWith('[centreon_agent] ', $this->errorMessage($response));
        self::assertEquals([$hidden], $this->storedParameters($id)['hosts']);
    }

    public function testItRefusesWhatAnotherConfigurationUsesAndAnotherType(): void
    {
        $pollerId = $this->insertPoller('poller');
        $usedPollerId = $this->insertPoller('used');
        $id = $this->insertAgentConfiguration('agents', [$pollerId]);
        $this->insertAgentConfiguration('used', [$usedPollerId]);
        $adminId = $this->contactId();
        $this->insertToken('token', $adminId);
        $this->login();

        $stored = $this->storedParameters($id);

        $this->update($id, [$pollerId], ['name' => 'used']);
        self::assertResponseStatusCodeSame(409);

        $response = $this->update($id, [$pollerId, $usedPollerId]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringStartsWith('[poller_ids] ', $this->errorMessage($response));

        $response = $this->update($id, [$pollerId], [
            'telegraf' => null,
            'centreon_agent' => [...$this->centreonAgent(), 'tokens' => [['name' => 'token', 'creator_id' => $adminId]]],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringStartsWith('[centreon_agent] ', $this->errorMessage($response));

        self::assertSame($stored, $this->storedParameters($id));
        self::assertSame([$pollerId], $this->linkedPollerIds($id));
        self::assertSame('agents', $this->getAgentConfiguration($id)['name']);
        self::assertFalse($this->isPollerFlagged($pollerId));
    }

    public function testItRefusesToAddAPollerTheUserDoesNotReach(): void
    {
        $pollerId = $this->insertPoller('reached');
        $hiddenPollerId = $this->insertPoller('hidden');
        $id = $this->insertAgentConfiguration('agents', [$pollerId]);
        $this->loginAsEditor([$pollerId]);

        $response = $this->update($id, [$pollerId, $hiddenPollerId]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringStartsWith('[poller_ids] ', $this->errorMessage($response));
        self::assertSame([$pollerId], $this->linkedPollerIds($id));
    }

    public function testItIsUnknownToAUserWhoDoesNotReachEveryPoller(): void
    {
        $pollerId = $this->insertPoller('reached');
        $id = $this->insertAgentConfiguration('agents', [$pollerId, $this->insertPoller('hidden')]);
        $this->loginAsEditor([$pollerId]);

        $this->update($id, [$pollerId]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testItKeepsTheCentralOfACloudPlatformForItsAdministrators(): void
    {
        $this->onACloudPlatform();
        $centralId = $this->insertPoller('central', isLocal: true);
        $pollerId = $this->insertPoller('poller');
        $id = $this->insertAgentConfiguration('agents', [$centralId, $pollerId]);

        $this->loginAsEditor([$centralId, $pollerId]);
        $this->update($id, [$pollerId]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([$centralId, $pollerId], $this->linkedPollerIds($id));

        $this->login();
        $this->update($id, [$centralId]);
        self::assertResponseIsSuccessful();
    }

    public function testItLetsAnEditorChangeTheConfigurationOfTheCentralOnPremise(): void
    {
        $centralId = $this->insertPoller('central', isLocal: true);
        $id = $this->insertAgentConfiguration('agents', [$centralId]);
        $this->loginAsEditor([$centralId]);

        $this->update($id, [$centralId], ['name' => 'renamed']);

        self::assertResponseIsSuccessful();
    }

    /**
     * @param list<int> $pollerIds
     * @param array<string, mixed> $overrides
     */
    private function update(int $id, array $pollerIds, array $overrides = []): ResponseInterface
    {
        return $this->request('PUT', self::ENDPOINT . '/' . $id, [
            'json' => ['name' => 'agents', 'poller_ids' => $pollerIds, 'telegraf' => $this->telegraf(), ...$overrides],
        ]);
    }
}
