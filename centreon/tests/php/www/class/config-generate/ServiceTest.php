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

require_once __DIR__ . '/../../../../../www/class/config-generate/service.class.php';

beforeEach(function (): void {
    // The constructor boots the backend, which the cache bookkeeping does not need.
    $this->service = (new ReflectionClass(Service::class))->newInstanceWithoutConstructor();

    $this->setProperty = fn (string $property, mixed $value) => (new ReflectionProperty(Service::class, $property))
        ->setValue($this->service, $value);
    $this->getProperty = fn (string $property): mixed => (new ReflectionProperty(Service::class, $property))
        ->getValue($this->service);
    $this->generate = fn (int $serviceId) => (new ReflectionMethod(Service::class, 'releaseAfterLastGeneration'))
        ->invoke($this->service, $serviceId);

    $this->fullRow = [
        'service_id' => 5,
        'service_description' => 'Ping',
        'register' => '1',
        'check_command' => 'check_ping',
        'macros' => ['_SERVICE_ID' => 5],
    ];
    ($this->setProperty)('service_cache', [5 => $this->fullRow, 6 => $this->fullRow]);
});

it('keeps the whole row of a service until its last expected generation', function (): void {
    $this->service->setExpectedGenerations([5 => 2]);

    ($this->generate)(5);

    expect(($this->getProperty)('service_cache')[5])->toBe($this->fullRow)
        ->and(($this->getProperty)('releasedServiceIds'))->toBe([]);
});

it('reduces the row of a service to the fields read later after its last expected generation', function (): void {
    $this->service->setExpectedGenerations([5 => 2]);

    ($this->generate)(5);
    ($this->generate)(5);

    expect(($this->getProperty)('service_cache')[5])->toBe([
        'service_id' => 5,
        'service_description' => 'Ping',
        'register' => '1',
    ])->and(($this->getProperty)('releasedServiceIds'))->toBe([5 => true]);
});

it('never reduces the row of a service missing from the expected generations', function (): void {
    $this->service->setExpectedGenerations([5 => 1]);

    ($this->generate)(6);
    ($this->generate)(6);

    expect(($this->getProperty)('service_cache')[6])->toBe($this->fullRow)
        ->and(($this->getProperty)('releasedServiceIds'))->toBe([]);
});

it('does not reduce a reloaded row again once its expected generations are used up', function (): void {
    $this->service->setExpectedGenerations([5 => 1]);
    ($this->generate)(5);

    // A link added during the export: the row is reloaded, then generated once more.
    ($this->setProperty)('service_cache', [5 => $this->fullRow]);
    ($this->generate)(5);

    expect(($this->getProperty)('service_cache')[5])->toBe($this->fullRow);
});

it('keeps the exported description when reloading a reduced row', function (): void {
    $this->service->setExpectedGenerations([5 => 1]);
    ($this->generate)(5);

    // The service was renamed during the export.
    $statement = $this->createMock(PDOStatement::class);
    $statement->method('fetchAll')->willReturn([array_replace($this->fullRow, ['service_description' => 'Pong'])]);
    ($this->setProperty)('stmt_service', $statement);

    (new ReflectionMethod(Service::class, 'reloadReleasedService'))->invoke($this->service, 5);

    expect(($this->getProperty)('service_cache')[5])->toBe($this->fullRow)
        ->and(($this->getProperty)('releasedServiceIds'))->toBe([]);
});

it('keeps the exported row and skips the generation when a reduced row can no longer be reloaded', function (): void {
    $this->service->setExpectedGenerations([5 => 1]);
    ($this->generate)(5);
    $reducedRow = ($this->getProperty)('service_cache')[5];

    // The service was disabled during the export: no active row comes back.
    $statement = $this->createMock(PDOStatement::class);
    $statement->method('fetchAll')->willReturn([]);
    ($this->setProperty)('stmt_service', $statement);

    $reloaded = (new ReflectionMethod(Service::class, 'reloadReleasedService'))->invoke($this->service, 5);

    expect($reloaded)->toBeFalse()
        ->and(($this->getProperty)('service_cache')[5])->toBe($reducedRow)
        ->and($reducedRow['service_description'])->toBe('Ping')
        ->and(($this->getProperty)('releasedServiceIds'))->toBe([5 => true]);
});

it('reloads a reduced row before generating the service again', function (): void {
    $this->service->setExpectedGenerations([5 => 1]);
    ($this->generate)(5);

    // The service was already written for this host: the generation stops right after the reload.
    ($this->setProperty)('done_cache', 1);
    ($this->setProperty)('use_cache', 1);
    ($this->setProperty)('exported', ['7.5' => 1]);
    $statement = $this->createMock(PDOStatement::class);
    $statement->expects($this->once())->method('fetchAll')->willReturn([$this->fullRow]);
    ($this->setProperty)('stmt_service', $statement);

    $description = $this->service->generateFromServiceId(7, 'host-7', 5);

    expect($description)->toBe('Ping')
        ->and(($this->getProperty)('service_cache')[5])->toBe($this->fullRow)
        ->and(($this->getProperty)('releasedServiceIds'))->toBe([]);
});

it('skips the generation of a reduced row that can no longer be reloaded', function (): void {
    $this->service->setExpectedGenerations([5 => 1]);
    ($this->generate)(5);

    // The service was disabled during the export: no active row comes back.
    ($this->setProperty)('done_cache', 1);
    ($this->setProperty)('use_cache', 1);
    $statement = $this->createMock(PDOStatement::class);
    $statement->method('fetchAll')->willReturn([]);
    ($this->setProperty)('stmt_service', $statement);

    expect($this->service->generateFromServiceId(7, 'host-7', 5))->toBeNull();
});
