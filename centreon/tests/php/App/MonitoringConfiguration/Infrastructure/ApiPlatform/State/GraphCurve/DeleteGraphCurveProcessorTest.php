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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve;

use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GraphCurveApiTestTrait;
use Tests\App\Shared\ApiTestCase;

final class DeleteGraphCurveProcessorTest extends ApiTestCase
{
    use GraphCurveApiTestTrait;
    private const URI = '/api/configuration/graph_curves/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGraphCurveFixtures();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('DELETE', self::URI . '1');

        self::assertResponseStatusCodeSame(401);
    }

    public function testItDeletesACurve(): void
    {
        $id = $this->insertCurve("{$this->tag} rta");
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_WRITE);

        $response = $this->request('DELETE', self::URI . $id);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $response->getContent());
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM giv_components_template WHERE compo_id = :id', ['id' => $id]));
    }

    public function testTheDefaultCurveCannotBeDeleted(): void
    {
        $this->login();

        $response = $this->request('DELETE', self::URI . $this->defaultCurveId());

        self::assertResponseStatusCodeSame(409);
        self::assertSame('The default curve cannot be deleted: make another curve the default first.', $response->toArray(false)['message']);
    }

    public function testAnUnknownCurveIsNotFound(): void
    {
        $this->login();

        $this->request('DELETE', self::URI . '999999999');

        self::assertResponseStatusCodeSame(404);
    }

    public function testItIsForbiddenWithThePageReadOnly(): void
    {
        $id = $this->insertCurve("{$this->tag} rta");
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_ONLY);

        $this->request('DELETE', self::URI . $id);

        self::assertResponseStatusCodeSame(403);
        self::assertSame("{$this->tag} rta", $this->storedCurve($id)['name']);
    }
}
