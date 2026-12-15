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

/**
 * The curve form's service selector reuses the service choices of the service group form: only its route and its
 * gate are the curves' own.
 */
final class ListGraphCurveServicesTest extends ApiTestCase
{
    use GraphCurveApiTestTrait;
    private const URI = '/api/configuration/graph_curves/services';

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

    public function testARestrictedUserGetsOnlyTheServicesTheirAccessGroupsGrant(): void
    {
        $hostId = $this->insertHost("web-{$this->tag}");
        $pingId = $this->insertService($hostId, 'Ping');
        $this->insertService($hostId, 'HTTP');
        $accessGroupId = $this->loginAsCurveUser(self::ACL_ACCESS_READ_WRITE);
        $this->grantService($accessGroupId, $hostId, $pingId);

        $body = $this->request('GET', self::URI, ['query' => ['search' => $this->tag]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            [['id' => $pingId, 'name' => "web-{$this->tag} / Ping", 'host' => ['id' => $hostId, 'name' => "web-{$this->tag}"]]],
            $this->withoutJsonLdKeys($body['member']),
        );
    }

    public function testItIsForbiddenWithThePageReadOnly(): void
    {
        $this->loginAsCurveUser(self::ACL_ACCESS_READ_ONLY);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to access services', $response->toArray(false)['message']);
    }
}
