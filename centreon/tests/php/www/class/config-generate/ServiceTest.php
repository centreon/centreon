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
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use ArrayIterator;
use Backend;
use PDOStatement;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Service;

require_once __DIR__ . '/../../../../../www/class/config-generate/service.class.php';

class ServiceTest extends TestCase
{
    private const FULL_ROW = [
        'service_id' => 5,
        'service_description' => 'Ping',
        'register' => '1',
        'check_command' => 'check_ping',
        'macros' => ['_SERVICE_ID' => 5],
    ];

    private Service $service;

    protected function setUp(): void
    {
        // The constructor boots the backend, which the cache bookkeeping does not need.
        $this->service = (new ReflectionClass(Service::class))->newInstanceWithoutConstructor();
        $this->setProperty('service_cache', [5 => self::FULL_ROW, 6 => self::FULL_ROW]);
    }

    public function testRowIsKeptWholeUntilTheLastExpectedGeneration(): void
    {
        $this->service->setExpectedGenerations([5 => 2]);

        $this->generate(5);

        $this->assertSame(self::FULL_ROW, $this->getProperty('service_cache')[5]);
        $this->assertSame([], $this->getProperty('releasedServiceIds'));
    }

    public function testRowIsReducedToTheFieldsReadLaterAfterTheLastExpectedGeneration(): void
    {
        $this->service->setExpectedGenerations([5 => 2]);

        $this->generate(5);
        $this->generate(5);

        $this->assertSame(
            ['service_id' => 5, 'service_description' => 'Ping', 'register' => '1'],
            $this->getProperty('service_cache')[5]
        );
        $this->assertSame([5 => true], $this->getProperty('releasedServiceIds'));
    }

    public function testRowMissingFromTheExpectedGenerationsIsNeverReduced(): void
    {
        $this->service->setExpectedGenerations([5 => 1]);

        $this->generate(6);
        $this->generate(6);

        $this->assertSame(self::FULL_ROW, $this->getProperty('service_cache')[6]);
        $this->assertSame([], $this->getProperty('releasedServiceIds'));
    }

    public function testReloadedRowIsNotReducedAgainOnceItsExpectedGenerationsAreUsedUp(): void
    {
        $this->service->setExpectedGenerations([5 => 1]);
        $this->generate(5);

        // A link added during the export: the row is reloaded, then generated once more.
        $this->setProperty('service_cache', [5 => self::FULL_ROW]);
        $this->generate(5);

        $this->assertSame(self::FULL_ROW, $this->getProperty('service_cache')[5]);
    }

    public function testReloadKeepsTheExportedDescription(): void
    {
        $this->service->setExpectedGenerations([5 => 1]);
        $this->generate(5);

        // The service was renamed during the export.
        $this->givenServiceQueryReturns([array_replace(self::FULL_ROW, ['service_description' => 'Pong'])]);

        (new ReflectionMethod(Service::class, 'reloadReleasedService'))->invoke($this->service, 5);

        $this->assertSame(self::FULL_ROW, $this->getProperty('service_cache')[5]);
        $this->assertSame([], $this->getProperty('releasedServiceIds'));
    }

    public function testRowThatCanNoLongerBeReloadedIsKeptAndSkipped(): void
    {
        $this->service->setExpectedGenerations([5 => 1]);
        $this->generate(5);
        $reducedRow = $this->getProperty('service_cache')[5];

        // The service was disabled during the export: no active row comes back.
        $this->givenServiceQueryReturns([]);

        $reloaded = (new ReflectionMethod(Service::class, 'reloadReleasedService'))->invoke($this->service, 5);

        $this->assertFalse($reloaded);
        $this->assertSame($reducedRow, $this->getProperty('service_cache')[5]);
        $this->assertSame('Ping', $reducedRow['service_description']);
        $this->assertSame([5 => true], $this->getProperty('releasedServiceIds'));
    }

    public function testReducedRowIsReloadedBeforeTheServiceIsGeneratedAgain(): void
    {
        $this->service->setExpectedGenerations([5 => 1]);
        $this->generate(5);

        // The service was already written for this host: the generation stops right after the reload.
        $this->setProperty('done_cache', 1);
        $this->setProperty('use_cache', 1);
        $this->setProperty('exported', ['7.5' => 1]);
        $statement = $this->createMock(PDOStatement::class);
        $statement->expects($this->once())->method('fetchAll')->willReturn([self::FULL_ROW]);
        $this->setProperty('stmt_service', $statement);

        $description = $this->service->generateFromServiceId(7, 'host-7', 5);

        $this->assertSame('Ping', $description);
        $this->assertSame(self::FULL_ROW, $this->getProperty('service_cache')[5]);
        $this->assertSame([], $this->getProperty('releasedServiceIds'));
    }

    public function testReducedRowThatCanNoLongerBeReloadedIsNotGenerated(): void
    {
        $this->service->setExpectedGenerations([5 => 1]);
        $this->generate(5);

        // The service was disabled during the export: no active row comes back.
        $this->setProperty('done_cache', 1);
        $this->setProperty('use_cache', 1);
        $this->givenServiceQueryReturns([]);

        $this->assertNull($this->service->generateFromServiceId(7, 'host-7', 5));
    }

    public function testServicesOfHostsAreLoadedWithoutReplacingCachedRows(): void
    {
        $reducedRow = ['service_id' => 5, 'service_description' => 'Ping', 'register' => '1'];
        $this->setProperty('service_cache', [5 => $reducedRow]);
        $db = $this->givenDatabase();
        $db->expects($this->once())
            ->method('iterateAssociative')
            ->with(
                $this->stringContains('host_service_relation'),
                $this->callback(static fn (QueryParameters $parameters): bool => array_map(
                    static fn (QueryParameter $parameter): array => [$parameter->name, $parameter->value],
                    $parameters->values()
                ) === [['hostId_0', 7], ['hostId_1', 8]])
            )
            ->willReturn(new ArrayIterator([
                ['service_id' => 5, 'service_description' => 'Ping renamed'],
                ['service_id' => 6, 'service_description' => 'Disk'],
            ]));

        $this->service->loadServicesOfHosts([7, 8]);

        $cache = $this->getProperty('service_cache');
        $this->assertSame($reducedRow, $cache[5]);
        $this->assertSame(['service_id' => 6, 'service_description' => 'Disk'], $cache[6]);
        $this->assertSame(1, $this->getProperty('done_cache'));
    }

    public function testNoServiceQueryIsRunForAnEmptyBatch(): void
    {
        $this->givenDatabase()->expects($this->never())->method('iterateAssociative');

        $this->service->loadServicesOfHosts([]);

        $this->assertSame(1, $this->getProperty('done_cache'));
    }

    private function givenDatabase(): ConnectionInterface&MockObject
    {
        // A mock: ConnectionInterface has too many methods for a hand-written fake.
        $db = $this->createMock(ConnectionInterface::class);
        $backend = (new ReflectionClass(Backend::class))->newInstanceWithoutConstructor();
        $backend->db = $db;
        $this->setProperty('backend_instance', $backend);

        return $db;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function givenServiceQueryReturns(array $rows): void
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetchAll')->willReturn($rows);
        $this->setProperty('stmt_service', $statement);
    }

    private function generate(int $serviceId): void
    {
        (new ReflectionMethod(Service::class, 'releaseAfterLastGeneration'))->invoke($this->service, $serviceId);
    }

    private function setProperty(string $property, mixed $value): void
    {
        (new ReflectionProperty(Service::class, $property))->setValue($this->service, $value);
    }

    private function getProperty(string $property): mixed
    {
        return (new ReflectionProperty(Service::class, $property))->getValue($this->service);
    }
}
