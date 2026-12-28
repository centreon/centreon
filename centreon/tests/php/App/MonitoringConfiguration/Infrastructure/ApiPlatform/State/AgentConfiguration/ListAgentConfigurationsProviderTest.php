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
use PHPUnit\Framework\Attributes\DataProvider;

final class ListAgentConfigurationsProviderTest extends AgentConfigurationApiTestCase
{
    public function testItRequiresAuthenticationAndThePage(): void
    {
        $this->request('GET', self::ENDPOINT);
        self::assertResponseStatusCodeSame(401);

        $this->loginWithoutPermission();
        $this->request('GET', self::ENDPOINT);
        self::assertResponseStatusCodeSame(403);
    }

    public function testItListsTheConfigurationsWithTheirPollers(): void
    {
        $centralId = $this->insertPoller('b-central', isLocal: true);
        $remoteId = $this->insertPoller('a-remote', isLocal: true);
        $this->connection->insert('remote_servers', [
            'server_id' => $remoteId,
            'ip' => '192.0.2.1',
            'version' => '26.10',
            'created_at' => '2026-01-01 00:00:00',
        ]);
        $id = $this->insertAgentConfiguration('agents', [$centralId, $remoteId], 'centreon-agent', ['agent_initiated' => false, 'poller_initiated' => true]);
        $this->insertAgentConfiguration('without poller', []);

        $this->login();
        /** @var array{member: list<array<string, mixed>>} $response */
        $response = $this->request('GET', self::ENDPOINT)->toArray();

        self::assertResponseIsSuccessful();
        self::assertMatchesResourceCollectionJsonSchema(AgentConfigurationResource::class);
        self::assertSame(self::ENDPOINT . '/' . $id, $response['member'][0]['@id']);
        self::assertSame([
            'id' => $id,
            'name' => 'agents',
            'type' => 'centreon-agent',
            'is_agent_initiated' => false,
            'pollers' => [
                ['id' => $remoteId, 'name' => 'a-remote', 'is_central' => false],
                ['id' => $centralId, 'name' => 'b-central', 'is_central' => true],
            ],
        ], $this->withoutMetadata($response['member'][0]));
        self::assertJsonContains(['totalItems' => 1]);
    }

    public function testItListsAConfigurationWhoseParametersAreNoLongerAccepted(): void
    {
        $this->insertAgentConfiguration('agents', [$this->insertPoller('poller')], parameters: ['conf_server_port' => 0]);

        $this->login();

        self::assertSame(['agents'], $this->listNames());
    }

    public function testItFiltersSortsAndPaginates(): void
    {
        $firstPollerId = $this->insertPoller('poller 1');
        $secondPollerId = $this->insertPoller('poller 2');
        $thirdPollerId = $this->insertPoller('poller 3');
        $this->insertAgentConfiguration('beta', [$firstPollerId], 'centreon-agent');
        $this->insertAgentConfiguration('alpha', [$secondPollerId]);
        $this->insertAgentConfiguration('100%', [$thirdPollerId]);
        $this->login();

        self::assertSame(['100%', 'alpha', 'beta'], $this->listNames());
        self::assertSame(['beta', 'alpha', '100%'], $this->listNames('sort[name]=desc'));
        self::assertSame(['alpha'], $this->listNames('name[lk]=LPH'));
        self::assertSame(['100%'], $this->listNames('name[lk]=%25'));
        self::assertSame(['beta'], $this->listNames('type[]=centreon-agent'));
        self::assertSame(['100%', 'alpha', 'beta'], $this->listNames('type[]=centreon-agent&type[]=telegraf'));
        self::assertSame(['alpha', 'beta'], $this->listNames("poller_id[]={$firstPollerId}&poller_id[]={$secondPollerId}"));
        self::assertSame(['alpha'], $this->listNames("poller_id[]={$firstPollerId}&poller_id[]={$secondPollerId}&type[]=telegraf"));

        self::assertSame(['beta'], $this->listNames('itemsPerPage=2&page=2'));
        self::assertJsonContains(['totalItems' => 3]);
    }

    #[DataProvider('invalidQueries')]
    public function testItRefusesAnInvalidFilter(string $query): void
    {
        $this->login();

        $this->request('GET', self::ENDPOINT . '?' . $query);

        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidQueries(): iterable
    {
        yield 'unknown type' => ['type[]=unknown'];

        yield 'type that is not a list' => ['type=telegraf'];

        yield 'poller that is not an id' => ['poller_id[]=abc'];

        yield 'unknown sort' => ['sort[configuration]=asc'];
    }

    public function testItOnlyListsWhatTheUserFullyReaches(): void
    {
        $pollerId = $this->insertPoller('reached');
        $otherPollerId = $this->insertPoller('reached too');
        $hiddenPollerId = $this->insertPoller('hidden');
        $this->insertAgentConfiguration('reached', [$pollerId]);
        $this->insertAgentConfiguration('partly', [$otherPollerId, $hiddenPollerId]);

        $this->loginAsEditor([$pollerId, $otherPollerId]);
        self::assertSame(['reached'], $this->listNames());
        self::assertJsonContains(['totalItems' => 1]);

        $this->loginAsEditor([$this->insertPoller('without agents')]);
        self::assertSame([], $this->listNames());
    }

    public function testItListsEveryConfigurationToAGroupWithoutPollerRestriction(): void
    {
        $this->insertAgentConfiguration('agents', [$this->insertPoller('poller')]);

        $this->loginAsEditor([]);

        self::assertSame(['agents'], $this->listNames());
    }

    /**
     * @return list<string>
     */
    private function listNames(string $query = ''): array
    {
        /** @var array{member: list<array{name: string}>} $response */
        $response = $this->request('GET', self::ENDPOINT . '?' . $query)->toArray();

        return array_column($response['member'], 'name');
    }
}
