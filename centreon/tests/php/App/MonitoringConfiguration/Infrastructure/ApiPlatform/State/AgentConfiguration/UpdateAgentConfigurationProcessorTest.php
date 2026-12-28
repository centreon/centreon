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
    }

    private function errorMessage(ResponseInterface $response): string
    {
        /** @var array{message: string} $error */
        $error = $response->toArray(throw: false);

        return $error['message'];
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
