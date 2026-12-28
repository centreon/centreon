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

final class DeleteAgentConfigurationProcessorTest extends AgentConfigurationApiTestCase
{
    public function testItRequiresAuthenticationAndThePage(): void
    {
        $id = $this->insertAgentConfiguration('agents', [$this->insertPoller('poller')]);
        $this->request('DELETE', self::ENDPOINT . '/' . $id);
        self::assertResponseStatusCodeSame(401);

        $this->loginWithoutPermission();
        $this->request('DELETE', self::ENDPOINT . '/' . $id);
        self::assertResponseStatusCodeSame(403);
    }

    public function testItDeletesTheConfigurationAndItsLinks(): void
    {
        $pollerId = $this->insertPoller('poller');
        $id = $this->insertAgentConfiguration('agents', [$pollerId]);
        $this->login();

        $this->request('DELETE', self::ENDPOINT . '/' . $id);
        self::assertResponseStatusCodeSame(204);

        $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertResponseStatusCodeSame(404);
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM ac_poller_relation WHERE poller_id = ?', [$pollerId]));
        self::assertTrue($this->isPollerFlagged($pollerId));
    }

    public function testItDeletesAConfigurationWhoseParametersAreNoLongerAccepted(): void
    {
        $id = $this->insertAgentConfiguration('agents', [$this->insertPoller('poller')], 'centreon-agent');
        $this->storeParameters($id, $this->parametersNoLongerAccepted());
        $this->login();

        $this->request('DELETE', self::ENDPOINT . '/' . $id);

        self::assertResponseStatusCodeSame(204);
    }

    public function testItIsUnknownToAUserWhoDoesNotReachEveryPoller(): void
    {
        $pollerId = $this->insertPoller('reached');
        $id = $this->insertAgentConfiguration('agents', [$pollerId, $this->insertPoller('hidden')]);
        $this->loginAsEditor([$pollerId]);

        $this->request('DELETE', self::ENDPOINT . '/' . $id);

        self::assertResponseStatusCodeSame(404);
    }

    public function testItKeepsTheCentralOfACloudPlatformForItsAdministrators(): void
    {
        $this->onACloudPlatform();
        $centralId = $this->insertPoller('central', isLocal: true);
        $id = $this->insertAgentConfiguration('agents', [$centralId]);

        $this->loginAsEditor([$centralId]);
        $this->request('DELETE', self::ENDPOINT . '/' . $id);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$centralId], $this->linkedPollerIds($id));

        $this->login();
        $this->request('DELETE', self::ENDPOINT . '/' . $id);
        self::assertResponseStatusCodeSame(204);
    }
}
