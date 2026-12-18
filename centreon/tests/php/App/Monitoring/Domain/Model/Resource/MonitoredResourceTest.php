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

namespace Tests\App\Monitoring\Domain\Model\Resource;

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MonitoredResourceTest extends TestCase
{
    public function testAHostHasNoServiceDescription(): void
    {
        $host = new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 3);

        self::assertTrue($host->isHost());
        self::assertSame('web-01', $host->hostName);
        self::assertNull($host->serviceDescription);
        self::assertSame(3, $host->pollerId);
        self::assertNull($host->serviceDisplayName);
    }

    public function testAServiceKeepsItsDescriptionAndItsDisplayName(): void
    {
        $service = new MonitoredResource(new MonitoredResourceId(12, 34), '_Module_Meta', 'meta_5', pollerId: 1, serviceDisplayName: 'Total traffic');

        self::assertFalse($service->isHost());
        self::assertSame('meta_5', $service->serviceDescription);
        self::assertSame('Total traffic', $service->serviceDisplayName);
    }

    /**
     * @return iterable<string, array{MonitoredResourceId, string, string|null, int}>
     */
    public static function provideInvalidResources(): iterable
    {
        yield 'empty host name' => [new MonitoredResourceId(12), '', null, 1];

        yield 'zero poller id' => [new MonitoredResourceId(12), 'web-01', null, 0];

        yield 'host with a service description' => [new MonitoredResourceId(12), 'web-01', 'ping', 1];

        yield 'service without description' => [new MonitoredResourceId(12, 34), 'web-01', null, 1];

        yield 'service with an empty description' => [new MonitoredResourceId(12, 34), 'web-01', '', 1];
    }

    #[DataProvider('provideInvalidResources')]
    public function testItRejectsAnInconsistentResource(MonitoredResourceId $id, string $hostName, ?string $serviceDescription, int $pollerId): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MonitoredResource($id, $hostName, $serviceDescription, $pollerId);
    }
}
