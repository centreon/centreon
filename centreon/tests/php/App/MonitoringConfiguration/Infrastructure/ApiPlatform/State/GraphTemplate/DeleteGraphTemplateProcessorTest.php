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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate;

use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GraphTemplateApiTestTrait;
use Tests\App\Shared\ApiTestCase;

final class DeleteGraphTemplateProcessorTest extends ApiTestCase
{
    use GraphTemplateApiTestTrait;
    private const URI = '/api/configuration/graph_templates/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGraphTemplateFixtures();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('DELETE', self::URI . '1');

        self::assertResponseStatusCodeSame(401);
    }

    public function testItDeletesATemplateAndItsUsersFallBackToTheDefault(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a");
        $this->connection->insert('meta_service', ['meta_name' => $this->tag, 'graph_id' => $id]);
        $this->connection->insert('command', ['command_name' => $this->tag, 'command_line' => 'true', 'graph_id' => $id]);
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_WRITE);

        $response = $this->request('DELETE', self::URI . $id);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $response->getContent());
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM giv_graphs_template WHERE graph_id = :id', ['id' => $id]));
        self::assertNull($this->connection->fetchOne('SELECT graph_id FROM meta_service WHERE meta_name = :tag', ['tag' => $this->tag]));
        self::assertNull($this->connection->fetchOne('SELECT graph_id FROM command WHERE command_name = :tag', ['tag' => $this->tag]));
    }

    public function testTheDefaultTemplateCannotBeDeleted(): void
    {
        $this->login();

        $response = $this->request('DELETE', self::URI . $this->defaultGraphTemplateId());

        self::assertResponseStatusCodeSame(409);
        self::assertSame(
            'The default graph template cannot be deleted: make another template the default first.',
            $response->toArray(false)['message'],
        );
    }

    public function testAnUnknownTemplateIsNotFound(): void
    {
        $this->login();

        $this->request('DELETE', self::URI . '999999999');

        self::assertResponseStatusCodeSame(404);
    }

    public function testItIsForbiddenWithThePageReadOnly(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a");
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_ONLY);

        $this->request('DELETE', self::URI . $id);

        self::assertResponseStatusCodeSame(403);
        self::assertSame("{$this->tag} a", $this->storedGraphTemplate($id)['name']);
    }
}
