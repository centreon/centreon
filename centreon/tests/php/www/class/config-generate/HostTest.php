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

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\ConnectionInterface;
use Core\Macro\Domain\Model\Macro;

require_once __DIR__ . '/../../../../../www/class/config-generate/host.class.php';

beforeEach(function (): void {
    // The constructor boots the kernel and the backend, which the macro helpers do not need.
    $this->host = (new ReflectionClass(Host::class))->newInstanceWithoutConstructor();

    $this->callPrivate = fn (string $method, mixed ...$arguments): mixed => (new ReflectionMethod(Host::class, $method))
        ->invoke($this->host, ...$arguments);

    /**
     * @param Macro[] $macros
     *
     * @return string[]
     */
    $this->names = static fn (array $macros): array => array_map(
        static fn (Macro $macro): string => $macro->getName(),
        $macros
    );

    // A mock: ConnectionInterface has too many methods for a hand-written fake.
    $this->givenDatabase = function (): ConnectionInterface {
        $db = $this->createMock(ConnectionInterface::class);
        $backend = (new ReflectionClass(Backend::class))->newInstanceWithoutConstructor();
        $backend->db = $db;
        (new ReflectionProperty(Host::class, 'backend_instance'))->setValue($this->host, $backend);

        return $db;
    };

    // Macros in the order they are returned by the database.
    $this->macros = [
        new Macro(1, 3, 'A', 'a'),
        new Macro(2, 1, 'B', 'b'),
        new Macro(3, 2, 'C', 'c'),
        new Macro(4, 1, 'D', 'd'),
        new Macro(5, 3, 'E', 'e'),
    ];
});

it('collects the macros of the given owners in their original order', function (): void {
    $index = ($this->callPrivate)('indexMacrosByOwnerId', $this->macros);

    $macros = ($this->callPrivate)('collectMacrosOfOwners', $index, [1, 3]);

    expect(($this->names)($macros))->toBe(['A', 'B', 'D', 'E']);
});

it('ignores duplicate and unknown owners when collecting macros', function (): void {
    $index = ($this->callPrivate)('indexMacrosByOwnerId', $this->macros);

    $macros = ($this->callPrivate)('collectMacrosOfOwners', $index, [1, 3, 1, 99]);

    expect(($this->names)($macros))->toBe(['A', 'B', 'D', 'E']);
});

it('collects no macro from an empty index', function (): void {
    $index = ($this->callPrivate)('indexMacrosByOwnerId', []);

    expect(($this->callPrivate)('collectMacrosOfOwners', $index, [1, 2]))->toBe([]);
});

it('splits host macros between direct and template macros', function (): void {
    // Host 100 inherits from templates 20 then 10, host 999 is unrelated.
    $index = ($this->callPrivate)('indexMacrosByOwnerId', [
        new Macro(1, 10, 'FROM_TPL_10', 'a'),
        new Macro(2, 100, 'DIRECT', 'b'),
        new Macro(3, 999, 'UNRELATED', 'c'),
        new Macro(4, 20, 'FROM_TPL_20', 'd'),
    ]);

    [$directMacros, $templateMacros] = ($this->callPrivate)('resolveHostMacrosFromCache', 100, [20, 10], $index, true);

    expect(($this->names)($directMacros))->toBe(['DIRECT'])
        ->and(($this->names)($templateMacros))->toBe(['FROM_TPL_10', 'FROM_TPL_20'])
        ->and(array_map(
            static fn (Macro $macro): bool => $macro->shouldBeEncrypted(),
            [...$directMacros, ...$templateMacros]
        ))->each->toBeTrue();
});

it('splits service macros between direct and template macros for each service', function (): void {
    // Services 200 and 201 share template 1, service 300 is not linked to the host.
    $index = ($this->callPrivate)('indexMacrosByOwnerId', [
        new Macro(1, 1, 'FROM_TPL', 'a'),
        new Macro(2, 200, 'DIRECT_200', 'b'),
        new Macro(3, 300, 'UNRELATED', 'c'),
        new Macro(4, 201, 'DIRECT_201', 'd'),
    ]);

    [$serviceMacros, $templateMacros] = ($this->callPrivate)(
        'resolveServiceMacrosFromCache',
        [200, 201],
        [200 => [1], 201 => [1]],
        $index,
        false
    );

    expect(($this->names)($serviceMacros))->toBe(['DIRECT_200', 'DIRECT_201'])
        ->and(($this->names)($templateMacros))->toBe(['FROM_TPL', 'FROM_TPL'])
        ->and(array_map(
            static fn (Macro $macro): bool => $macro->shouldBeEncrypted(),
            [...$serviceMacros, ...$templateMacros]
        ))->each->toBeFalse();
});

it('writes each attribute of a host on a single line', function (): void {
    $file = fopen('php://memory', 'w+');
    (new ReflectionProperty(AbstractObject::class, 'fp'))->setValue($this->host, $file);

    ($this->callPrivate)('writeObject', [
        'host_name' => 'my-host',
        'alias' => "first line\r\nsecond line",
        'notes' => "first line\nsecond line",
        'macros' => ["_CUSTOM\nNAME" => "first line\rsecond line"],
    ]);

    rewind($file);
    $written = (string) stream_get_contents($file);

    expect($written)->toBe(
        "\ndefine host {\n"
        . sprintf("    %-30s %s \n", 'host_name', 'my-host')
        . sprintf("    %-30s %s \n", 'alias', 'first line second line')
        . sprintf("    %-30s %s \n", 'notes', 'first line second line')
        . sprintf("    %-30s %s \n", '_CUSTOM NAME', 'first line second line')
        . "}\n"
    );
});

it('keeps the hosts and names read at the start of the export when loading a batch', function (): void {
    // Host 2 was renamed and host 3 disabled during the export, host 4 was deleted.
    $db = ($this->givenDatabase)();
    $db->expects($this->once())
        ->method('fetchAllAssociativeIndexed')
        ->with(
            $this->logicalNot($this->logicalOr(
                $this->stringContains('host_activate'),
                $this->stringContains('nagios_server_id')
            )),
            $this->callback(static fn (QueryParameters $parameters): bool => $parameters->length() === 4)
        )
        ->willReturn([
            1 => ['host_name' => 'alpha', 'host_address' => '10.0.0.1'],
            2 => ['host_name' => 'renamed', 'host_address' => '10.0.0.2'],
            3 => ['host_name' => 'gamma', 'host_address' => '10.0.0.3', 'host_activate' => '0'],
        ]);
    (new ReflectionProperty(Host::class, 'hosts'))->setValue($this->host, [
        1 => ['host_id' => 1, 'host_name' => 'alpha'],
        2 => ['host_id' => 2, 'host_name' => 'beta'],
        3 => ['host_id' => 3, 'host_name' => 'gamma'],
        4 => ['host_id' => 4, 'host_name' => 'delta'],
    ]);

    $keptHostIds = ($this->callPrivate)('loadHostRows', [1, 2, 3, 4]);

    $hosts = (new ReflectionProperty(Host::class, 'hosts'))->getValue($this->host);
    expect($keptHostIds)->toBe([1, 2, 3])
        ->and(array_keys($hosts))->toBe([1, 2, 3])
        ->and(array_column($hosts, 'host_name'))->toBe(['alpha', 'beta', 'gamma'])
        ->and($hosts[2]['host_address'])->toBe('10.0.0.2');
});

it('loads the relations of a batch by host, without checking the poller again', function (): void {
    // Host 1 was moved to another poller during the export: its relations are still loaded.
    $db = ($this->givenDatabase)();
    $db->expects($this->exactly(8))
        ->method('iterateNumeric')
        ->with(
            $this->logicalNot($this->stringContains('nagios_server_id')),
            $this->callback(static fn (QueryParameters $parameters): bool => array_map(
                static fn ($parameter): array => [$parameter->name, $parameter->value],
                $parameters->values()
            ) === [['hostId_0', 1]])
        )
        ->willReturnCallback(static fn (): ArrayIterator => new ArrayIterator([[1, 10]]));
    (new ReflectionProperty(Host::class, 'hosts'))->setValue($this->host, [1 => ['host_id' => 1, 'host_name' => 'alpha']]);

    ($this->callPrivate)('preloadHostRelations', [1]);

    $host = (new ReflectionProperty(Host::class, 'hosts'))->getValue($this->host)[1];
    foreach (['htpl', 'contacts_cache', 'contact_groups_cache', 'hostCategories', 'hg', 'parents_cache', 'services_cache', 'services_hg_cache'] as $relation) {
        expect($host[$relation])->toBe([10]);
    }
});
