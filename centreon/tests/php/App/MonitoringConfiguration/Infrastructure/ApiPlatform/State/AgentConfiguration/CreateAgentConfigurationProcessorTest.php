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
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentConfigurationResource;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class CreateAgentConfigurationProcessorTest extends AgentConfigurationApiTestCase
{
    public function testItRequiresAuthenticationAndThePage(): void
    {
        $body = $this->telegrafBody([$this->insertPoller('poller')]);
        $this->create($body);
        self::assertResponseStatusCodeSame(401);

        $this->loginWithoutPermission();
        $this->create($body);
        self::assertResponseStatusCodeSame(403);
    }

    public function testItCreatesATelegrafConfiguration(): void
    {
        $pollerId = $this->insertPoller('poller');
        $this->login();

        $response = $this->create($this->telegrafBody([$pollerId], [
            'name' => '  agents  ',
            'telegraf' => [...$this->telegraf(), 'conf_certificate' => 'conf.crt'],
        ]));

        self::assertResponseStatusCodeSame(201);
        self::assertMatchesResourceItemJsonSchema(AgentConfigurationResource::class);
        $created = $this->withoutMetadata($response->toArray());
        self::assertSame('agents', $created['name']);
        self::assertIsInt($created['id']);
        self::assertSame($created, $this->getAgentConfiguration($created['id']));
        self::assertJsonContains(['type' => 'telegraf', 'connection_mode' => 'secure', 'telegraf' => $this->withoutMetadata($this->telegraf())]);

        self::assertTrue($this->isPollerFlagged($pollerId));
        self::assertSame([CmaConfigurationParameters::BROKER_MODULE_DIRECTIVE], $this->brokerModules($pollerId));
    }

    public function testItStoresACentreonAgentConfigurationLikeTheFormerApi(): void
    {
        $adminId = $this->contactId();
        $this->insertToken('token', $adminId);
        $hostId = $this->insertHost('server');
        $this->login();

        $response = $this->create($this->centreonAgentBody([$this->insertPoller('poller')], [
            'poller_initiated' => true,
            'create_host_auto' => true,
            'tokens' => [['name' => 'token', 'creator_id' => $adminId]],
            'hosts' => [[
                'id' => $hostId, 'address' => '192.0.2.2', 'port' => 4317, 'token' => ['name' => 'token', 'creator_id' => $adminId],
                'poller_ca_certificate' => 'ca.crt', 'poller_ca_name' => 'ca',
            ]],
        ]));

        self::assertResponseStatusCodeSame(201);
        $id = $response->toArray()['id'];
        self::assertIsInt($id);
        self::assertEquals([
            ...$this->centreonAgent(),
            'poller_initiated' => true,
            'create_host_auto' => true,
            'tokens' => [['name' => 'token', 'creator_id' => $adminId]],
            'hosts' => [[
                'id' => $hostId, 'address' => '192.0.2.2', 'port' => 4317, 'token' => ['name' => 'token', 'creator_id' => $adminId],
                'poller_ca_certificate' => '/etc/pki/ca.crt', 'poller_ca_name' => 'ca',
            ]],
        ], $this->storedParameters($id));
    }

    public function testItRollsBackWhenAPollerHasNoEngineConfiguration(): void
    {
        $pollerId = $this->insertPoller('poller');
        $this->connection->delete('cfg_nagios', ['nagios_server_id' => $pollerId]);
        $this->login();

        $this->assertRefused('poller_ids', $this->telegrafBody([$pollerId]));

        self::assertFalse($this->connection->fetchOne("SELECT id FROM agent_configuration WHERE name = 'agents'"));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidTelegrafBodies')]
    public function testItRefusesAnInvalidTelegrafConfiguration(string $path, array $overrides): void
    {
        $this->login();

        $this->assertRefused($path, $this->telegrafBody([$this->insertPoller('poller')], $overrides));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function invalidTelegrafBodies(): iterable
    {
        yield 'no name' => ['name', ['name' => ' ']];

        yield 'name too long' => ['name', ['name' => str_repeat('a', 256)]];

        yield 'no poller' => ['poller_ids', ['poller_ids' => []]];

        yield 'unknown poller' => ['poller_ids', ['poller_ids' => [999999]]];

        yield 'no parameters' => ['', ['telegraf' => null]];

        yield 'two types' => ['', ['centreon_agent' => ['poller_initiated' => true]]];

        yield 'no port' => ['telegraf.conf_server_port', ['telegraf' => ['conf_server_port' => null]]];

        yield 'port out of range' => ['telegraf.conf_server_port', ['telegraf' => ['conf_server_port' => 65536]]];

        yield 'certificate extension' => ['telegraf.conf_certificate', ['telegraf' => ['conf_server_port' => 1443, 'conf_certificate' => 'conf.txt']]];

        yield 'private key extension' => ['telegraf.conf_private_key', ['telegraf' => ['conf_server_port' => 1443, 'conf_private_key' => 'conf.crt']]];

        yield 'percent sign in the path' => ['telegraf.otel_ca_certificate', ['telegraf' => ['conf_server_port' => 1443, 'otel_ca_certificate' => '/tmp/100%.crt']]];

        yield 'too many pollers' => ['poller_ids', ['poller_ids' => range(1, 1001)]];

        yield 'relative path' => ['telegraf.otel_ca_certificate', ['telegraf' => ['conf_server_port' => 1443, 'otel_ca_certificate' => '../ca.crt']]];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('invalidCentreonAgentParameters')]
    public function testItRefusesInvalidCentreonAgentParameters(string $path, array $parameters): void
    {
        $adminId = $this->contactId();
        $this->insertToken('token', $adminId);
        $this->login();

        $this->assertRefused($path, $this->centreonAgentBody([$this->insertPoller('poller')], [
            'tokens' => [['name' => 'token', 'creator_id' => $adminId]],
            ...$parameters,
        ]));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function invalidCentreonAgentParameters(): iterable
    {
        $host = ['id' => 1, 'address' => '192.0.2.2', 'port' => 4317, 'token' => ['name' => 'token', 'creator_id' => 1]];

        yield 'no connection mode' => ['centreon_agent', ['agent_initiated' => false]];

        yield 'no port' => ['centreon_agent.port', ['port' => null]];

        yield 'certificate extension' => ['centreon_agent.otel_public_certificate', ['otel_public_certificate' => 'otel.txt']];

        yield 'percent sign in the address' => ['centreon_agent.hosts[0].address', ['poller_initiated' => true, 'hosts' => [[...$host, 'address' => '100%s']]]];

        yield 'too many tokens' => ['centreon_agent.tokens', ['tokens' => array_fill(0, 1001, $host['token'])]];

        yield 'no token' => ['centreon_agent.tokens', ['tokens' => []]];

        yield 'unknown token' => ['centreon_agent', ['tokens' => [['name' => 'unknown', 'creator_id' => 1]]]];

        yield 'host without token' => ['centreon_agent.hosts[0].token', ['poller_initiated' => true, 'hosts' => [[...$host, 'token' => null]]]];

        yield 'host address' => ['centreon_agent.hosts[0].address', ['poller_initiated' => true, 'hosts' => [[...$host, 'address' => 'not an address']]]];

        yield 'blank host address' => ['centreon_agent.hosts[0].address', ['poller_initiated' => true, 'hosts' => [[...$host, 'address' => '   ']]]];

        yield 'host port' => ['centreon_agent.hosts[0].port', ['poller_initiated' => true, 'hosts' => [[...$host, 'port' => 0]]]];
    }

    /**
     * @param array<string, mixed> $columns
     */
    #[DataProvider('unusableTokens')]
    public function testItRefusesATokenThatIsNotUsable(array $columns): void
    {
        $adminId = $this->contactId();
        $this->insertToken('token', $adminId, $columns);
        $this->login();

        $this->assertRefused('centreon_agent', $this->centreonAgentBody(
            [$this->insertPoller('poller')],
            ['tokens' => [['name' => 'token', 'creator_id' => $adminId]]],
        ));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unusableTokens(): iterable
    {
        yield 'revoked' => [['is_revoked' => 1]];

        yield 'expired' => [['expiration_date' => 1]];

        yield 'of a poller' => [['type' => 'poller']];
    }

    public function testItRefusesANameOrAPollerAlreadyUsed(): void
    {
        $usedPollerId = $this->insertPoller('used');
        $this->insertAgentConfiguration('Used', [$usedPollerId]);
        $freePollerId = $this->insertPoller('free');
        $this->login();

        $this->create($this->telegrafBody([$freePollerId], ['name' => 'used']));
        self::assertResponseStatusCodeSame(409);
        $this->assertRefused('poller_ids', $this->telegrafBody([$usedPollerId, $freePollerId]));
    }

    public function testItOnlyChecksWhatTheEnabledConnectionsUse(): void
    {
        $adminId = $this->contactId();
        $token = ['name' => 'token', 'creator_id' => $adminId];
        $this->insertToken('token', $adminId);
        $hostId = $this->insertHost('server');
        $this->login();

        $this->create($this->centreonAgentBody([$this->insertPoller('poller')], [
            'tokens' => [$token],
            'hosts' => [['id' => null, 'address' => '', 'port' => 0]],
        ]));
        self::assertResponseStatusCodeSame(201);

        $this->create([...$this->centreonAgentBody([$this->insertPoller('other')], [
            'agent_initiated' => false,
            'poller_initiated' => true,
            'port' => 0,
            'otel_public_certificate' => 'otel.txt',
            'tokens' => [['name' => '', 'creator_id' => null]],
            'hosts' => [['id' => $hostId, 'address' => ' 192.0.2.2 ', 'port' => 4317, 'token' => $token]],
        ]), 'name' => 'other']);
        self::assertResponseStatusCodeSame(201);
        self::assertJsonContains(['centreon_agent' => ['tokens' => [], 'hosts' => [['address' => '192.0.2.2']]]]);

        $this->create([...$this->centreonAgentBody([$this->insertPoller('without TLS')], ['tokens' => [$token], 'otel_public_certificate' => 'otel.txt']), 'name' => 'without TLS', 'connection_mode' => 'no-tls']);
        self::assertResponseStatusCodeSame(201);
    }

    public function testItStoresTokensAndHostsAsLists(): void
    {
        $adminId = $this->contactId();
        $this->insertToken('token', $adminId);
        $token = ['name' => 'token', 'creator_id' => $adminId];
        $host = ['id' => $this->insertHost('server'), 'address' => '192.0.2.2', 'port' => 4317, 'token' => $token];
        $this->login();

        $response = $this->create($this->centreonAgentBody([$this->insertPoller('poller')], [
            'poller_initiated' => true,
            'tokens' => [5 => $token],
            'hosts' => [5 => $host],
        ]));
        self::assertResponseStatusCodeSame(201);

        /** @var array{id: int} $created */
        $created = $response->toArray();
        $parameters = $this->storedParameters($created['id']);
        self::assertIsArray($parameters['tokens']);
        self::assertIsArray($parameters['hosts']);
        self::assertSame([[0], [0]], [array_keys($parameters['tokens']), array_keys($parameters['hosts'])]);
    }

    public function testItKeepsAUserToTheirPollersHostsAndTokens(): void
    {
        $pollerId = $this->insertPoller('reached');
        $hiddenPollerId = $this->insertPoller('hidden');
        $adminId = $this->contactId();
        $this->insertToken('admin token', $adminId);
        $hostId = $this->insertHost('hidden host');
        ['contactId' => $contactId] = $this->loginAsEditor([$pollerId]);
        $this->insertToken('own token', $contactId);
        $ownToken = ['name' => 'own token', 'creator_id' => $contactId];

        $this->assertRefused('poller_ids', $this->telegrafBody([$pollerId, $hiddenPollerId]));
        $this->assertRefused('centreon_agent', $this->centreonAgentBody([$pollerId], ['tokens' => [['name' => 'admin token', 'creator_id' => $adminId]]]));
        $this->assertRefused('centreon_agent', $this->centreonAgentBody([$pollerId], [
            'poller_initiated' => true,
            'tokens' => [$ownToken],
            'hosts' => [['id' => $hostId, 'address' => '192.0.2.2', 'port' => 4317, 'token' => $ownToken]],
        ]));

        $this->create($this->centreonAgentBody([$pollerId], ['tokens' => [$ownToken]]));
        self::assertResponseStatusCodeSame(201);
    }

    public function testItLetsAUserWhoManagesTokensUseTheTokensOfOthers(): void
    {
        $pollerId = $this->insertPoller('reached');
        $adminId = $this->contactId();
        $this->insertToken('admin token', $adminId);
        ['accessGroupId' => $accessGroupId] = $this->loginAsEditor([$pollerId]);
        $this->connection->executeStatement(
            "INSERT INTO acl_actions_rules (acl_action_rule_id, acl_action_name) SELECT acl_action_id, 'manage_tokens' FROM acl_group_actions_relations WHERE acl_group_id = ?",
            [$accessGroupId],
        );

        $this->create($this->centreonAgentBody([$pollerId], ['tokens' => [['name' => 'admin token', 'creator_id' => $adminId]]]));

        self::assertResponseStatusCodeSame(201);
    }

    public function testItKeepsTheCentralOfACloudPlatformForItsAdministrators(): void
    {
        $this->onACloudPlatform();
        $centralId = $this->insertPoller('central', isLocal: true);

        $this->loginAsEditor([$centralId]);
        $this->create($this->telegrafBody([$centralId]));
        self::assertResponseStatusCodeSame(403);

        $this->login();
        $this->create($this->telegrafBody([$centralId]));
        self::assertResponseStatusCodeSame(201);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function assertRefused(string $path, array $body): void
    {
        $response = $this->create($body);

        self::assertResponseStatusCodeSame(422);
        /** @var array{message: string} $error */
        $error = $response->toArray(throw: false);
        self::assertSame(1, preg_match_all('/^\[(.*)\] .+$/m', $error['message'], $matches), $error['message']);
        self::assertSame([$path], $matches[1]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function create(array $body): ResponseInterface
    {
        return $this->request('POST', self::ENDPOINT, ['json' => $body]);
    }

    /**
     * @param list<int> $pollerIds
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function telegrafBody(array $pollerIds, array $overrides = []): array
    {
        return ['name' => 'agents', 'poller_ids' => $pollerIds, 'telegraf' => $this->telegraf(), ...$overrides];
    }

    /**
     * @param list<int> $pollerIds
     * @param array<string, mixed> $parameters
     *
     * @return array<string, mixed>
     */
    private function centreonAgentBody(array $pollerIds, array $parameters): array
    {
        return ['name' => 'agents', 'poller_ids' => $pollerIds, 'centreon_agent' => [...$this->centreonAgent(), ...$parameters]];
    }
}
