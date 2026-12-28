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

final class UnlinkAgentConfigurationPollerProcessorTest extends AgentConfigurationApiTestCase
{
    public function testItRequiresAuthenticationAndThePage(): void
    {
        $pollerId = $this->insertPoller('poller');
        $id = $this->insertAgentConfiguration('agents', [$pollerId, $this->insertPoller('other')]);
        $this->unlink($id, $pollerId);
        self::assertResponseStatusCodeSame(401);

        $this->loginWithoutPermission();
        $this->unlink($id, $pollerId);
        self::assertResponseStatusCodeSame(403);
    }

    public function testItRemovesThePollerButNeverTheLastOne(): void
    {
        $pollerId = $this->insertPoller('poller');
        $keptPollerId = $this->insertPoller('kept');
        $id = $this->insertAgentConfiguration('agents', [$pollerId, $keptPollerId]);
        $this->login();

        $this->unlink($id, $pollerId);
        self::assertResponseStatusCodeSame(204);
        self::assertTrue($this->isPollerFlagged($pollerId));
        self::assertTrue($this->isPollerFlagged($keptPollerId));

        /** @var list<array{id: int}> $pollers */
        $pollers = $this->getAgentConfiguration($id)['pollers'];
        self::assertSame([$keptPollerId], array_column($pollers, 'id'));

        $this->unlink($id, $pollerId);
        self::assertResponseStatusCodeSame(404);

        $this->unlink($id, $keptPollerId);
        self::assertResponseStatusCodeSame(409);
    }

    public function testItLeavesTheParametersAsTheyAre(): void
    {
        $pollerId = $this->insertPoller('poller');
        $id = $this->insertAgentConfiguration('agents', [$pollerId, $this->insertPoller('kept')], 'centreon-agent');
        $this->storeParameters($id, $this->parametersNoLongerAccepted());
        $this->login();

        $this->unlink($id, $pollerId);

        self::assertResponseStatusCodeSame(204);
        self::assertEquals($this->parametersNoLongerAccepted(), $this->storedParameters($id));
    }

    public function testItIsUnknownToAUserWhoDoesNotReachEveryPoller(): void
    {
        $pollerId = $this->insertPoller('reached');
        $id = $this->insertAgentConfiguration('agents', [$pollerId, $this->insertPoller('hidden')]);
        $this->loginAsEditor([$pollerId]);

        $this->unlink($id, $pollerId);

        self::assertResponseStatusCodeSame(404);
    }

    public function testItKeepsTheCentralOfACloudPlatformForItsAdministrators(): void
    {
        $this->onACloudPlatform();
        $centralId = $this->insertPoller('central', isLocal: true);
        $pollerId = $this->insertPoller('poller');
        $id = $this->insertAgentConfiguration('agents', [$centralId, $pollerId]);

        $this->loginAsEditor([$centralId, $pollerId]);
        $this->unlink($id, $pollerId);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([$centralId, $pollerId], $this->linkedPollerIds($id));

        $this->login();
        $this->unlink($id, $pollerId);
        self::assertResponseStatusCodeSame(204);
    }

    public function testItLetsAnEditorTakeAPollerFromTheCentralOnPremise(): void
    {
        $centralId = $this->insertPoller('central', isLocal: true);
        $pollerId = $this->insertPoller('poller');
        $id = $this->insertAgentConfiguration('agents', [$centralId, $pollerId]);
        $this->loginAsEditor([$centralId, $pollerId]);

        $this->unlink($id, $pollerId);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([$centralId], $this->linkedPollerIds($id));
    }

    private function unlink(int $id, int $pollerId): void
    {
        $this->request('DELETE', self::ENDPOINT . "/{$id}/pollers/{$pollerId}");
    }
}
