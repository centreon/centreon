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

namespace Tests\www\class\ConfigGenerate;

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\ConnectionInterface;
use ArrayIterator;
use Backend;
use Host;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

require_once __DIR__ . '/../../../../../www/class/config-generate/host.class.php';

class HostParentsOrderTest extends TestCase
{
    private Host $host;

    protected function setUp(): void
    {
        // The constructor boots the kernel and the backend, which the ordering does not need.
        $this->host = (new ReflectionClass(Host::class))->newInstanceWithoutConstructor();
    }

    public function testParentsAreGeneratedBeforeTheirChildren(): void
    {
        // 1 has parents 4 and 3, 3 has parent 5, 2 has none.
        $this->givenPollerHosts([1, 2, 3, 4, 5]);
        $this->givenParentLinks([[1, 3], [1, 4], [3, 5]]);

        $this->orderParentsFirst();

        $this->assertSame([5, 3, 4, 1, 2], $this->hostIdsInGenerationOrder());
    }

    public function testHostsWithoutParentsKeepTheirOrder(): void
    {
        $this->givenPollerHosts([3, 1, 2]);
        $this->givenParentLinks([]);

        $this->orderParentsFirst();

        $this->assertSame([3, 1, 2], $this->hostIdsInGenerationOrder());
    }

    public function testParentsOutsideThePollerAreIgnored(): void
    {
        // 99 is on another poller: it is not written, so it does not move 1.
        $this->givenPollerHosts([2, 1]);
        $this->givenParentLinks([[1, 99]]);

        $this->orderParentsFirst();

        $this->assertSame([2, 1], $this->hostIdsInGenerationOrder());
    }

    public function testCycleOfParentsKeepsEveryHostOnce(): void
    {
        $this->givenPollerHosts([1, 2, 3]);
        $this->givenParentLinks([[1, 2], [2, 1]]);

        $this->orderParentsFirst();

        $this->assertEqualsCanonicalizing([1, 2, 3], $this->hostIdsInGenerationOrder());
        $this->assertCount(3, $this->hostIdsInGenerationOrder());
    }

    public function testNamesAreKeptWhenReordering(): void
    {
        $this->givenPollerHosts([1, 2]);
        $this->givenParentLinks([[1, 2]]);

        $this->orderParentsFirst();

        $hosts = (new ReflectionProperty(Host::class, 'hosts'))->getValue($this->host);
        $this->assertSame([2 => ['host_id' => 2, 'host_name' => 'host-2'], 1 => ['host_id' => 1, 'host_name' => 'host-1']], $hosts);
    }

    /**
     * @param list<int> $hostIds IDs and order returned by loadHostNames()
     */
    private function givenPollerHosts(array $hostIds): void
    {
        $hosts = [];
        foreach ($hostIds as $hostId) {
            $hosts[$hostId] = ['host_id' => $hostId, 'host_name' => "host-{$hostId}"];
        }
        (new ReflectionProperty(Host::class, 'hosts'))->setValue($this->host, $hosts);
    }

    /**
     * @param list<array{int, int}> $links (host ID, parent ID) of the hosts of the poller
     */
    private function givenParentLinks(array $links): void
    {
        // A mock: ConnectionInterface has too many methods for a hand-written fake.
        $db = $this->createMock(ConnectionInterface::class);
        $db->expects($this->once())
            ->method('iterateNumeric')
            ->with(
                $this->stringContains('host_hostparent_relation'),
                $this->callback(static fn (QueryParameters $parameters): bool => $parameters->length() === 1)
            )
            ->willReturn(new ArrayIterator($links));
        $backend = (new ReflectionClass(Backend::class))->newInstanceWithoutConstructor();
        $backend->db = $db;
        (new ReflectionProperty(Host::class, 'backend_instance'))->setValue($this->host, $backend);
    }

    private function orderParentsFirst(): void
    {
        (new ReflectionMethod(Host::class, 'orderParentsFirst'))->invoke($this->host, 1);
    }

    /**
     * @return list<int>
     */
    private function hostIdsInGenerationOrder(): array
    {
        return array_keys((new ReflectionProperty(Host::class, 'hosts'))->getValue($this->host));
    }
}
