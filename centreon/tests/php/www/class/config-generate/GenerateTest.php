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

require_once __DIR__ . '/../../../../../www/class/config-generate/generate.class.php';

beforeEach(function (): void {
    // The constructors boot the kernel and the database connections, which these helpers do not need.
    $this->generate = (new ReflectionClass(Generate::class))->newInstanceWithoutConstructor();
    $backend = (new ReflectionClass(Backend::class))->newInstanceWithoutConstructor();
    $backend->db_cs = $this->createMock(PDO::class);
    (new ReflectionProperty(Generate::class, 'backend_instance'))->setValue($this->generate, $backend);
    $this->storageDb = $backend->db_cs;

    $this->callPrivate = fn (string $method, mixed ...$arguments): mixed => (new ReflectionMethod(Generate::class, $method))
        ->invoke($this->generate, ...$arguments);

    $this->existingRows = [10 => [100 => ['host-a', 'Ping']]];
});

it('indexes the index_data names of the given hosts by host and service', function (): void {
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
    $rows = ($this->callPrivate)('findIndexDataNames', [10, '10', '11']);

    expect($rows)->toBe([10 => [100 => ['host-a', 'Ping'], 101 => ['host-a', null]]]);
});

it('considers a row up to date only when it exists with the same names', function (
    int $hostId,
    int $serviceId,
    ?string $hostName,
    ?string $serviceDescription,
    bool $expected,
): void {
    expect(($this->callPrivate)(
        'isIndexDataUpToDate',
        $this->existingRows,
        $hostId,
        $serviceId,
        $hostName,
        $serviceDescription
    ))->toBe($expected);
})->with([
    'same names' => [10, 100, 'host-a', 'Ping', true],
    'missing row' => [10, 101, 'host-a', 'Ping', false],
    'renamed host' => [10, 100, 'host-b', 'Ping', false],
    'renamed service' => [10, 100, 'host-a', 'Ping-2', false],
]);
