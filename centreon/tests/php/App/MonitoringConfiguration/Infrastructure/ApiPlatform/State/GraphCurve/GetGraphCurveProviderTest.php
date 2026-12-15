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

final class GetGraphCurveProviderTest extends ApiTestCase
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
        $this->request('GET', self::URI . '1');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAUserWithThePageReadOnlyReadsACurve(): void
    {
        $hostId = $this->insertHost("web-{$this->tag}");
        $serviceId = $this->insertService($hostId, 'ping');
        $id = $this->insertCurve("{$this->tag} rta", [
            'host_id' => $hostId,
            'service_id' => $serviceId,
            'ds_legend' => 'Round trip',
            'ds_color_line_mode' => '0',
            'ds_color_line' => '#FF0000',
            'ds_filled' => '1',
            'ds_color_area' => '#00FF00',
            'ds_transparency' => '25',
            'ds_invert' => '1',
            'ds_stack' => '1',
            'ds_order' => 3,
            'ds_min' => '1',
            'ds_max' => '0',
            'ds_average' => '1',
            'ds_minmax_int' => '1',
            'comment' => 'note',
        ]);
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_ONLY);

        $body = $this->request('GET', self::URI . $id)->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame("/api/configuration/graph_curves/{$id}", $body['@id']);
        self::assertSame([
            'id' => $id,
            'name' => "{$this->tag} rta",
            'metric_name' => "{$this->tag} rta",
            'service' => ['host_id' => $hostId, 'service_id' => $serviceId, 'host_name' => "web-{$this->tag}", 'service_name' => 'ping'],
            'legend' => 'Round trip',
            'color_mode' => 'manual',
            'line_color' => '#FF0000',
            'is_filled' => true,
            'area_color' => '#00FF00',
            'transparency' => 25,
            'is_inverted' => true,
            'is_stacked' => true,
            'order' => 3,
            'legend_values' => ['minimum' => true, 'maximum' => false, 'average' => true],
            'round_min_max' => true,
            'is_default' => false,
            'comment' => 'note',
        ], $this->withoutJsonLdKeys($body));
    }

    public function testTheServiceOfACurveLeftWithoutItsServiceHasNoName(): void
    {
        $id = $this->insertCurve("{$this->tag} rta", ['host_id' => 999_999_998, 'service_id' => 999_999_999]);
        $this->login();

        $body = $this->request('GET', self::URI . $id)->toArray();

        self::assertSame(['host_id' => 999_999_998, 'service_id' => 999_999_999], $this->withoutJsonLdKeys($body['service']));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownIds(): iterable
    {
        yield 'unknown' => ['999999999'];

        yield 'zero' => ['0'];

        yield 'leading zero' => ['007'];
    }

    #[DataProvider('unknownIds')]
    public function testAnUnknownCurveIsNotFound(string $id): void
    {
        $this->login();

        $this->request('GET', self::URI . $id);

        self::assertResponseStatusCodeSame(404);
    }

    public function testItIsForbiddenWithoutThePage(): void
    {
        $id = $this->insertCurve("{$this->tag} rta");
        $this->loginAsCurveUser(null);

        $response = $this->request('GET', self::URI . $id);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to view graph curves', $response->toArray(false)['message']);
    }
}
