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

use Backend;
use Generate;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

require_once __DIR__ . '/../../../../../www/class/config-generate/generate.class.php';

class GenerateTest extends TestCase
{
    private const EXISTING_ROWS = [10 => [100 => ['host-a', 'Ping']]];

    private Generate $generate;

    private PDO&MockObject $storageDb;

    protected function setUp(): void
    {
        // The constructors boot the kernel and the database connections, which these helpers do not need.
        $this->generate = (new ReflectionClass(Generate::class))->newInstanceWithoutConstructor();
        $backend = (new ReflectionClass(Backend::class))->newInstanceWithoutConstructor();
        $this->storageDb = $this->createMock(PDO::class);
        $backend->db_cs = $this->storageDb;
        (new ReflectionProperty(Generate::class, 'backend_instance'))->setValue($this->generate, $backend);
    }

    public function testIndexDataNamesAreIndexedByHostAndService(): void
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetch')->willReturnOnConsecutiveCalls(
            ['host_id' => '10', 'service_id' => '100', 'host_name' => 'host-a', 'service_description' => 'Ping'],
            ['host_id' => '10', 'service_id' => '101', 'host_name' => 'host-a', 'service_description' => null],
            false
        );
        $statement->expects($this->exactly(2))->method('bindValue')
            ->with($this->anything(), $this->isInt(), PDO::PARAM_INT);
        $this->storageDb->expects($this->once())->method('prepare')->willReturn($statement);

        // Duplicate IDs and IDs given as strings are queried once, as integers.
        $rows = $this->callPrivate('findIndexDataNames', [10, '10', '11']);

        $this->assertSame([10 => [100 => ['host-a', 'Ping'], 101 => ['host-a', null]]], $rows);
    }

    /**
     * @return iterable<string, array{int, int, ?string, ?string, bool}>
     */
    public static function indexDataRows(): iterable
    {
        yield 'same names' => [10, 100, 'host-a', 'Ping', true];

        yield 'missing row' => [10, 101, 'host-a', 'Ping', false];

        yield 'renamed host' => [10, 100, 'host-b', 'Ping', false];

        yield 'renamed service' => [10, 100, 'host-a', 'Ping-2', false];
    }

    #[DataProvider('indexDataRows')]
    public function testRowIsUpToDateOnlyWhenItExistsWithTheSameNames(
        int $hostId,
        int $serviceId,
        ?string $hostName,
        ?string $serviceDescription,
        bool $expected,
    ): void {
        $this->assertSame($expected, $this->callPrivate(
            'isIndexDataUpToDate',
            self::EXISTING_ROWS,
            $hostId,
            $serviceId,
            $hostName,
            $serviceDescription
        ));
    }

    private function callPrivate(string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod(Generate::class, $method))->invoke($this->generate, ...$arguments);
    }
}
