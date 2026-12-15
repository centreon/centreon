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

namespace Tests\App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Application\Service\GraphCurveServiceChecker;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\Service;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceName;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveServiceNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class GraphCurveServiceCheckerTest extends TestCase
{
    private FakeServiceRepository $services;

    private GraphCurveServiceChecker $checker;

    protected function setUp(): void
    {
        $this->services = new FakeServiceRepository();
        $this->services->services[20] = new Service(new ServiceId(20), new ServiceName('ping'), new HostId(10), true, null);
        $this->services->hiddenPairs = [['hostId' => 10, 'serviceId' => 20]];
        $this->checker = new GraphCurveServiceChecker($this->services);
    }

    public function testAServiceOfTheHostIsAccessibleToAnUnrestrictedActor(): void
    {
        $this->checker->assertAccessible($this->pair(10, 20), TestActingUsers::unrestricted());

        $this->expectNotToPerformAssertions();
    }

    public function testAServiceTheActorCanSeeIsAccessible(): void
    {
        $this->services->hiddenPairs = [];

        $this->checker->assertAccessible($this->pair(10, 20), TestActingUsers::restricted(7));

        $this->expectNotToPerformAssertions();
    }

    public function testAServiceHiddenFromARestrictedActorIsReportedAsNotFound(): void
    {
        $this->expectException(GraphCurveServiceNotFoundException::class);

        $this->checker->assertAccessible($this->pair(10, 20), TestActingUsers::restricted(7));
    }

    public function testAServiceOfAnotherHostIsNotFound(): void
    {
        try {
            $this->checker->assertAccessible($this->pair(11, 20), TestActingUsers::unrestricted());
            self::fail('The service is not linked to that host.');
        } catch (GraphCurveServiceNotFoundException $exception) {
            self::assertSame(['service' => ['host_id' => 11, 'service_id' => 20]], $exception->criteria);
        }
    }

    public function testAnUnknownServiceIsNotFound(): void
    {
        $this->expectException(GraphCurveServiceNotFoundException::class);

        $this->checker->assertAccessible($this->pair(10, 21), TestActingUsers::unrestricted());
    }

    private function pair(int $hostId, int $serviceId): HostServicePair
    {
        return new HostServicePair(new HostId($hostId), new ServiceId($serviceId));
    }
}
