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

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveServiceOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\GraphCurveResourceBuilder;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve\GraphCurveResourceTransformer;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceRepository;

final class GraphCurveResourceBuilderTest extends TestCase
{
    public function testItNamesTheServiceOfEachCurveInTheirOrder(): void
    {
        $hosts = new FakeHostRepository();
        $hosts->hosts[10] = new Host(
            id: new HostId(10),
            name: new HostName('web'),
            alias: null,
            address: new HostAddress('127.0.0.1'),
            activated: true,
            pollerId: new PollerId(1),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
        );
        $services = new FakeServiceRepository();
        $services->names = [20 => 'ping'];

        $builder = new GraphCurveResourceBuilder(new GraphCurveResourceTransformer(), $hosts, $services);

        $resources = $builder->buildAll([
            $this->curve(1, new HostServicePair(new HostId(10), new ServiceId(20))),
            $this->curve(2),
            // left without its host and service
            $this->curve(3, new HostServicePair(new HostId(11), new ServiceId(21))),
        ]);

        self::assertSame([1, 2, 3], array_map(static fn (GraphCurveResource $resource): int => $resource->id, $resources));
        self::assertEquals(new GraphCurveServiceOutput(10, 20, 'web', 'ping'), $resources[0]->service);
        self::assertNull($resources[1]->service);
        self::assertEquals(new GraphCurveServiceOutput(11, 21, null, null), $resources[2]->service);
        self::assertSame(2, $builder->build($this->curve(2))->id);
    }

    public function testItBuildsNothingFromNoCurve(): void
    {
        self::assertSame([], (new GraphCurveResourceBuilder(new GraphCurveResourceTransformer(), new FakeHostRepository(), new FakeServiceRepository()))->buildAll([]));
    }

    private function curve(int $id, ?HostServicePair $service = null): GraphCurve
    {
        return new GraphCurve(new GraphCurveId($id), new GraphCurveName("curve {$id}"), new GraphCurveMetricName("metric_{$id}"), service: $service);
    }
}
