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

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GraphCurveApiTestTrait;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

final class ListGraphCurvesProviderTest extends ApiTestCase
{
    use GraphCurveApiTestTrait;
    private const URI = '/api/configuration/graph_curves';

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

    public function testItListsAPageOfTheCurvesMatchingTheSearch(): void
    {
        $hostId = $this->insertHost("web-{$this->tag}");
        $serviceId = $this->insertService($hostId, 'ping');
        $this->insertCurve("{$this->tag} a", ['ds_name' => 'a']);
        $scopedId = $this->insertCurve("{$this->tag} b", ['ds_name' => 'b', 'host_id' => $hostId, 'service_id' => $serviceId]);
        $this->insertCurve('other', ['ds_name' => "{$this->tag}_c"]);
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_ONLY);

        $body = $this->request('GET', self::URI, ['query' => ['search' => $this->tag, 'page' => '2', 'itemsPerPage' => '1']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertCount(1, $member);
        self::assertSame("/api/configuration/graph_curves/{$scopedId}", $member[0]['@id']);
        self::assertSame(
            ['host_id' => $hostId, 'service_id' => $serviceId, 'host_name' => "web-{$this->tag}", 'service_name' => 'ping'],
            $this->withoutJsonLdKeys($member[0]['service']),
        );
    }

    public function testItFiltersOnTheNameOrTheMetricName(): void
    {
        $this->insertCurve("{$this->tag} traffic", ['ds_name' => "{$this->tag}_in"]);
        $this->insertCurve("{$this->tag} cpu", ['ds_name' => "{$this->tag}_traffic"]);
        $this->login();

        self::assertSame(["{$this->tag} traffic"], $this->names(['name' => ['lk' => "{$this->tag} traf"]]));
        self::assertSame(["{$this->tag} cpu"], $this->names(['metric_name' => ['lk' => "{$this->tag}_traf"]]));
    }

    public function testItSortsOnTheRequestedField(): void
    {
        $this->insertCurve("{$this->tag} b", ['ds_name' => "{$this->tag}_1", 'ds_order' => 2]);
        $this->insertCurve("{$this->tag} a", ['ds_name' => "{$this->tag}_2", 'ds_order' => 1]);
        $this->login();

        self::assertSame(["{$this->tag} a", "{$this->tag} b"], $this->names(['search' => $this->tag]));
        self::assertSame(["{$this->tag} b", "{$this->tag} a"], $this->names(['search' => $this->tag, 'sort' => ['order' => 'desc']]));
        self::assertSame(["{$this->tag} b", "{$this->tag} a"], $this->names(['search' => $this->tag, 'sort' => ['metric_name' => 'asc']]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badParameters(): iterable
    {
        yield 'unknown sort field' => [['sort' => ['comment' => 'asc']]];

        yield 'invalid sort direction' => [['sort' => ['name' => 'up']]];

        yield 'name without operator' => [['name' => 'a']];

        yield 'search as an object' => [['search' => ['lk' => 'a']]];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('badParameters')]
    public function testABadParameterIsABadRequest(array $query): void
    {
        $this->login();

        $this->request('GET', self::URI, ['query' => $query]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testItIsForbiddenWithoutThePage(): void
    {
        $this->loginAsCurveUser(null);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to list graph curves', $response->toArray(false)['message']);
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<string>
     */
    private function names(array $query): array
    {
        $body = $this->request('GET', self::URI, ['query' => $query])->toArray();
        self::assertResponseStatusCodeSame(200);

        /** @var list<array{name: string}> $member */
        $member = $body['member'];

        return array_column($member, 'name');
    }
}
