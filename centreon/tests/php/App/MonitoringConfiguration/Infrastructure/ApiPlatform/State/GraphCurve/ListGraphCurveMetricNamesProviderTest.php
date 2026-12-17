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

use Doctrine\DBAL\Connection;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GraphCurveApiTestTrait;
use Tests\App\Shared\ApiTestCase;

final class ListGraphCurveMetricNamesProviderTest extends ApiTestCase
{
    use GraphCurveApiTestTrait;
    private const URI = '/api/configuration/graph_curves/metric_names';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGraphCurveFixtures();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItListsAPageOfTheMetricNamesMatchingTheSearch(): void
    {
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        foreach (["{$this->tag}_a", "{$this->tag}_b", "{$this->tag}_b", "{$this->tag}_c"] as $index => $name) {
            $realTimeConnection->insert('metrics', ['index_id' => $index, 'metric_name' => $name]);
        }
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_WRITE);

        $body = $this->request('GET', self::URI, ['query' => ['search' => mb_strtoupper($this->tag), 'page' => '2', 'itemsPerPage' => '1']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $body['totalItems'], 'the pages up to this one, and one name of the next');
        self::assertSame([['name' => "{$this->tag}_b"]], $this->withoutJsonLdKeys($body['member']));
        self::assertIsArray($body['view']);
        self::assertArrayHasKey('next', $body['view']);
    }

    public function testTheLastPageCountsTheNamesUpToIt(): void
    {
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        foreach (["{$this->tag}_a", "{$this->tag}_b", "{$this->tag}_c"] as $index => $name) {
            $realTimeConnection->insert('metrics', ['index_id' => $index, 'metric_name' => $name]);
        }
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_WRITE);

        $body = $this->request('GET', self::URI, ['query' => ['search' => $this->tag, 'page' => '2', 'itemsPerPage' => '2']])->toArray();

        self::assertSame(3, $body['totalItems']);
        self::assertSame([['name' => "{$this->tag}_c"]], $this->withoutJsonLdKeys($body['member']));
        self::assertIsArray($body['view']);
        self::assertArrayNotHasKey('next', $body['view']);
    }

    public function testItIsForbiddenWithThePageReadOnly(): void
    {
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_ONLY);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to access metric names', $response->toArray(false)['message']);
    }
}
